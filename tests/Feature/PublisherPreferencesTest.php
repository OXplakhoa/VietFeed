<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

// Nguồn báo: readers mark papers as primary / extra / hidden.
class PublisherPreferencesTest extends TestCase
{
    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        // Báo A has the higher prestige, so it leads for everyone else.
        foreach (['A' => 5, 'B' => 1, 'C' => 3] as $paper => $prestige) {
            $source = Source::create([
                'name' => "Báo {$paper} – Thời sự", 'url' => "https://{$paper}.test", 'feed_url' => "https://{$paper}.test/rss",
                'category_id' => $category->id, 'is_active' => true, 'prestige' => $prestige,
            ]);
            $this->a[$paper] = Article::create([
                'source_id' => $source->id, 'category_id' => $category->id, 'title' => "Tin của báo {$paper}", 'slug' => "tin-{$paper}",
                'description' => 'x', 'image_url' => "https://{$paper}.test/i.jpg", 'original_url' => "https://{$paper}.test/1", 'published_at' => now(),
            ]);
        }
        Cache::forget('home:v2:shared');
        Cache::forget('home:v2:catalog');
    }

    private function reader(array $prefs): User
    {
        return User::factory()->create(['publisher_prefs' => $prefs]);
    }

    public function test_profile_saves_choices_for_known_papers_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/profile/publishers', ['publishers' => [
            'Báo B' => 'primary', 'Báo C' => 'hidden', 'Báo A' => '', 'Báo lạ' => 'primary',
        ]])->assertRedirect();

        $this->assertSame([['publisher' => 'Báo B', 'level' => 'primary'], ['publisher' => 'Báo C', 'level' => 'hidden']], $user->fresh()->publisher_prefs);
        $this->actingAs($user)->put('/profile/publishers', ['publishers' => ['Báo B' => 'everything']])->assertSessionHasErrors('publishers.Báo B');
        $this->actingAs($user)->get('/profile?tab=so-thich')->assertOk()->assertSee('Tờ báo bạn tin đọc')->assertSee('Báo A');
    }

    public function test_home_leads_with_the_primary_paper_and_drops_hidden_ones(): void
    {
        $guest = $this->get('/')->assertOk()->assertSee('Tin của báo C');
        $this->assertSame((string) $this->a['A']->id, (string) $guest->viewData('lead')->id);

        $reader = $this->reader([['publisher' => 'Báo B', 'level' => 'primary'], ['publisher' => 'Báo C', 'level' => 'hidden']]);
        $response = $this->actingAs($reader)->get('/')->assertOk();
        $this->assertSame((string) $this->a['B']->id, (string) $response->viewData('lead')->id);
        $response->assertSee('Tin của báo A')->assertDontSee('Tin của báo C');
    }

    public function test_latest_hides_muted_papers_and_can_show_only_my_papers(): void
    {
        $reader = $this->reader([['publisher' => 'Báo B', 'level' => 'extra'], ['publisher' => 'Báo C', 'level' => 'hidden']]);
        $this->actingAs($reader);

        $this->get('/moi-nhat')->assertOk()->assertSee('Tin của báo A')->assertSee('Tin của báo B')->assertDontSee('Tin của báo C')
            ->assertSee('Nguồn của tôi');
        $this->get('/moi-nhat?mine=1')->assertOk()->assertSee('Tin của báo B')->assertDontSee('Tin của báo A');
        $html = $this->getJson('/api/articles?page=1&mine=1')->assertOk()->json('html');
        $this->assertStringContainsString('Tin của báo B', $html);
        $this->assertStringNotContainsString('Tin của báo A', $html);
    }
}
