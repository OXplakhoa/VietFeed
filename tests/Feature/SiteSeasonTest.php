<?php

namespace Tests\Feature;

use App\Authorization\Permissions;
use App\Content\SiteSeason;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class SiteSeasonTest extends TestCase
{
    private const MARK = 'data-season="tet"';

    public function test_a_super_admin_turns_tet_on_and_off_for_every_reader(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->get('/')->assertOk()->assertDontSee(self::MARK, false)->assertSee('favicon.svg', false);

        $this->actingAs($super)->put(route('admin.season.update'), ['season' => 'tet'])
            ->assertRedirect(route('admin.season.index'))->assertSessionHas('success');
        $this->assertSame(SiteSeason::TET, app(SiteSeason::class)->current());
        $this->get(route('admin.season.index'))->assertOk()->assertSee('Trang báo đang dùng: Tết');
        $this->get('/?season=none')->assertOk()->assertDontSee(self::MARK, false);
        $this->app['auth']->logout();
        $this->get('/')->assertOk()->assertSee(self::MARK, false)->assertSee('favicon-tet.svg', false);
        $this->get('/?season=none')->assertOk()->assertSee(self::MARK, false);

        $this->actingAs($super)->put(route('admin.season.update'), ['season' => 'none'])->assertSessionHas('success');
        $this->assertNull(app(SiteSeason::class)->current());
        $this->put(route('admin.season.update'), ['season' => 'he'])->assertSessionHasErrors('season');
    }

    public function test_only_a_super_admin_may_open_the_page_or_preview(): void
    {
        $this->get('/?season=tet')->assertOk()->assertDontSee(self::MARK, false);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'permissions' => Permissions::ALL]));
        $this->get(route('admin.season.index'))->assertForbidden();
        $this->put(route('admin.season.update'), ['season' => 'tet'])->assertForbidden();
        $this->get('/?season=tet')->assertOk()->assertDontSee(self::MARK, false);

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get('/?season=tet')->assertOk()->assertSee(self::MARK, false);
        $this->get('/')->assertOk()->assertDontSee(self::MARK, false);
    }

    public function test_an_editor_keeps_the_season_off_one_sad_article(): void
    {
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su', 'is_active' => true]);
        $source = Source::create(['name' => 'VnExpress', 'url' => 'https://vnexpress.net', 'feed_url' => 'https://vnexpress.net/rss', 'category_id' => $category->id, 'is_active' => true]);
        $fields = ['title' => 'Tin buồn', 'category_id' => $category->id, 'source_id' => $source->id];
        $article = Article::create($fields + ['slug' => 'tin-buon', 'original_url' => 'https://vnexpress.net/tin-buon', 'published_at' => now()]);
        $super = User::factory()->create(['role' => 'super_admin']);
        app(SiteSeason::class)->set(SiteSeason::TET, (string) $super->id);

        $page = route('articles.show', $article->slug);
        $this->get($page)->assertOk()->assertSee(self::MARK, false)->assertSee('data-inside', false);

        $save = fn (string $off) => $this->actingAs($super)
            ->put(route('admin.articles.update', $article), $fields + ['season_off' => $off])->assertSessionHasNoErrors();
        $save('1');
        $this->get($page)->assertOk()->assertDontSee(self::MARK, false)->assertDontSee('data-inside', false);
        $this->get('/')->assertOk()->assertSee(self::MARK, false);

        $save('0');
        $this->get($page)->assertOk()->assertSee(self::MARK, false);
    }

    public function test_an_unknown_value_or_an_outage_means_the_normal_look(): void
    {
        DB::connection('mongodb')->getCollection(SiteSeason::COLLECTION)->insertOne(['_id' => 'season', 'season' => 'he']);
        $this->assertNull(app(SiteSeason::class)->current());

        request()->attributes->replace();
        Cache::shouldReceive('remember')->once()->andThrow(new RuntimeException('down'));
        $this->assertNull(app(SiteSeason::class)->current());
    }
}
