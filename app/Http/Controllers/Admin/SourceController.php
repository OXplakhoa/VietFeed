<?php

namespace App\Http\Controllers\Admin;

use App\Content\ArticleCounts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSourceRequest;
use App\Http\Requests\Admin\UpdateSourceRequest;
use App\Jobs\FetchSourceFeedJob;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\FeedIngestionService;
use App\SourceHistory\SourceFetchHistory;
use App\Support\MongoCounts;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

class SourceController extends Controller
{
    use Answers;

    public function index(Request $request)
    {
        // Gate 3: articles live on Mongo — withCount SQL subquery can't join; attach
        // native counts and sort/paginate in PHP (identical numbers and order).
        $query = Source::with('category');

        if ($request->filled('q')) {
            $query->where('name', 'LIKE', "%{$request->q}%");
        }

        $articlesBySource = MongoCounts::byField('source_id');

        $sort = $request->input('sort', 'name');
        $dir = $request->input('dir', 'asc') === 'desc';
        $sources = $query->get()
            ->each(fn ($source) => $source->articles_count = (int) ($articlesBySource[$source->id] ?? 0))
            ->sortBy(fn ($source) => match ($sort) {
                'articles_count' => $source->articles_count,
                'last_fetched_at' => optional($source->last_fetched_at)->timestamp ?? 0,
                default => $source->name,
            }, SORT_REGULAR, $dir)->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $sources = new LengthAwarePaginator(
            $sources->forPage($page, $perPage),
            $sources->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $sources->withQueryString();

        return view('admin.sources.index', compact('sources'));
    }

    public function health(Request $request, SourceFetchHistory $history)
    {
        $query = Source::with('category');

        if ($request->filled('q')) {
            $query->where('name', 'LIKE', "%{$request->q}%");
        }

        if ($request->filled('category')) {
            $query->where('category_id', $request->string('category')->toString());
        }

        $sources = $query->get();

        $articlesBySource = MongoCounts::byField('source_id');
        $sources->each(fn ($source) => $source->articles_count = (int) ($articlesBySource[$source->id] ?? 0));

        if ($request->filled('status')) {
            $sources = $sources->filter(fn (Source $source) => $source->health_status === $request->string('status')->toString())->values();
        }

        $sort = $request->input('sort', 'name');
        $dir = $request->input('dir', 'asc') === 'desc';
        $sources = $sources->sortBy(function (Source $source) use ($sort) {
            return match ($sort) {
                'health_status' => $source->health_status,
                'last_successful_fetch_at' => optional($source->last_successful_fetch_at)->timestamp ?? 0,
                'consecutive_failures' => $source->consecutive_failures,
                default => $source->name,
            };
        }, SORT_REGULAR, $dir)->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 15;
        $paginated = new LengthAwarePaginator(
            $sources->forPage($page, $perPage),
            $sources->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $summary = collect(['healthy', 'warning', 'failed', 'stale', 'critical', 'disabled', 'never_fetched'])
            ->mapWithKeys(fn ($status) => [$status => $sources->where('health_status', $status)->count()]);

        $sourceLabels = Source::all(['_id', 'name'])->keyBy('id');
        $recentLogs = collect();
        $historyAvailable = true;
        try {
            $recentLogs = $history->global(20, fn ($id) => $sourceLabels->has($id), days: 7);
            $recentLogs->each(fn ($log) => $log->source = $sourceLabels[$log->source_id]);
            foreach ($paginated as $source) {
                $source->setRelation('fetchLogs', $history->forSource($source->id, 5, days: 7));
            }
        } catch (Throwable $e) {
            Log::warning('Source fetch history unavailable', ['exception_type' => $e::class]);
            $historyAvailable = false;
            $recentLogs = collect();
            foreach ($paginated as $source) {
                $source->setRelation('fetchLogs', collect());
            }
        }
        $categories = Category::orderBy('name')->get();

        return view('admin.sources.health', [
            'sources' => $paginated,
            'summary' => $summary,
            'recentLogs' => $recentLogs,
            'categories' => $categories,
            'historyAvailable' => $historyAvailable,
        ]);
    }

    public function test(Source $source, FeedIngestionService $service)
    {
        $result = $service->testSource($source);

        return back()->with('test_result', [
            'source' => $source->name,
            'status' => $result->status,
            'http_status' => $result->httpStatus,
            'items_found' => $result->itemsFound,
            'valid_items' => $result->validItems,
            'invalid_items' => $result->invalidItems,
            'missing_image_count' => $result->missingImageCount,
            'date_parse_error_count' => $result->dateParseErrorCount,
            'duration_ms' => $result->durationMs,
            'sample_items' => $result->sampleItems,
            'error_type' => $result->errorType,
            'error_message' => $result->errorMessage,
        ])->with('success', 'Đã chạy kiểm tra RSS cho nguồn tin.');
    }

    public function retry(Request $request, Source $source, SourceFetchHistory $history)
    {
        $job = new FetchSourceFeedJob($source->id);
        Bus::dispatch($job);
        $history->publish($job->attempt, 0, ['status' => 'queued']);

        return $this->done($request, 'Đã yêu cầu lấy lại tin từ '.$source->name.'.');
    }

    /** Sets the state the admin asked for, so an old page or an old undo never flips a newer change. */
    public function toggleActive(Request $request, Source $source)
    {
        $active = (bool) $request->validate(['active' => 'required|boolean'])['active'];
        $source->update(['is_active' => $active]);

        return $this->done($request, ($active ? 'Đã bật ' : 'Đã tắt ').$source->name.'.',
            ['url' => route('admin.sources.toggle-active', $source), 'method' => 'PATCH', 'data' => ['active' => $active ? 0 : 1]]);
    }

    public function create()
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.sources.create', compact('categories'));
    }

    public function store(StoreSourceRequest $request)
    {
        Source::create($request->validated());

        return redirect()->route('admin.sources.index')
            ->with('success', 'Đã thêm nguồn tin mới.');
    }

    public function show(Source $source, SourceFetchHistory $history)
    {
        $source->load('category');
        $articles = $source->articles()
            ->latest('published_at')
            ->paginate(15);
        ArticleCounts::attach($articles->getCollection());

        $historyAvailable = true;
        try {
            $recentLogs = $history->forSource($source->id, 15);
        } catch (Throwable $e) {
            Log::warning('Source fetch history unavailable', ['exception_type' => $e::class]);
            $historyAvailable = false;
            $recentLogs = collect();
        }

        return view('admin.sources.show', compact('source', 'articles', 'recentLogs', 'historyAvailable'));
    }

    public function edit(Source $source)
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.sources.edit', compact('source', 'categories'));
    }

    public function update(UpdateSourceRequest $request, Source $source)
    {
        $source->update($request->validated());

        return redirect()->route('admin.sources.index')
            ->with('success', 'Đã cập nhật nguồn tin.');
    }

    public function destroy(Source $source)
    {
        $source->delete();

        return redirect()->route('admin.sources.index')
            ->with('success', 'Đã xóa nguồn tin.');
    }
}
