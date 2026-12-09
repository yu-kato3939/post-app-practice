<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
    }

    private function draft(array $overrides = [], ?User $owner = null): Post
    {
        return Post::create(array_merge([
            'user_id' => ($owner ?? $this->user)->id,
            'category_id' => $this->category->id,
            'title' => '下書きタイトル',
            'content' => '下書き本文',
            'status' => Post::STATUS_DRAFT,
        ], $overrides));
    }

    // ---- 表示 ----

    public function test_タイムラインに下書きへのリンクがある(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('href="'.route('drafts.index').'"', false)
            ->assertSee('下書き');
    }

    public function test_下書き一覧にはホームへ戻るリンクがある(): void
    {
        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertOk()
            ->assertSee('← ホーム')
            ->assertSee('href="'.route('posts.index').'"', false);
    }

    public function test_下書き一覧にタイトル_トピック_本文_保存日時_編集_削除が出る(): void
    {
        $this->travelTo(now()->startOfSecond());
        $draft = $this->draft();

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSeeInOrder([now()->format('n月j日 H:i'), '雑記', '下書きタイトル', '下書き本文', '編集', '削除'])
            ->assertSee('href="'.route('posts.edit', $draft).'"', false)
            ->assertSee('action="'.route('posts.destroy', $draft).'"', false);
    }

    public function test_タイトルが空の下書きは_タイトルなし_と出る(): void
    {
        $this->draft(['title' => null]);

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSee('（タイトルなし）')
            ->assertSee('下書き本文');
    }

    public function test_本文が空の下書きは本文の欄を出さない(): void
    {
        $this->draft(['content' => null]);

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSee('下書きタイトル')
            ->assertDontSee('class="post-text"', false);
    }

    public function test_下書きが1件もないと下書きはありませんと出る(): void
    {
        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSee('下書きはありません。');
    }

    public function test_公開ポストしかなくても下書きはありませんと出る(): void
    {
        $this->draft(['status' => Post::STATUS_PUBLISHED, 'title' => '公開済みのポスト']);

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSee('下書きはありません。')
            ->assertDontSee('公開済みのポスト');
    }

    // ---- 並びと持ち主 ----

    public function test_最後に保存した順に並び同じ時刻でも後から作った方が上になる(): void
    {
        $this->travelTo(now()->startOfSecond());
        $oldest = $this->draft(['title' => '一番古い保存']);
        $this->draft(['title' => '同時刻のA']);
        $this->draft(['title' => '同時刻のB']);

        // 作成は一番古いが、最後に保存したのは一番新しい
        $this->travel(1)->hours();
        $oldest->update(['content' => '直した']);

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSeeInOrder(['一番古い保存', '同時刻のB', '同時刻のA']);
    }

    public function test_自分の下書きだけが並び他人の下書きは出ない(): void
    {
        $other = User::factory()->create();
        $this->draft(['title' => '自分の下書き']);
        $this->draft(['title' => '他人の下書き'], $other);

        $this->actingAs($this->user)
            ->get(route('drafts.index'))
            ->assertSee('自分の下書き')
            ->assertDontSee('他人の下書き');
    }

    public function test_下書きはタイムラインに出ない(): void
    {
        $other = User::factory()->create();
        $this->draft(['title' => '自分の下書き']);
        $this->draft(['title' => '他人の下書き'], $other);

        foreach ([$this->user, $other] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('posts.index'))
                ->assertDontSee('自分の下書き')
                ->assertDontSee('他人の下書き')
                ->assertSee('まだポストがありません。');
        }
    }

    public function test_未ログインでは下書き一覧を開けずログイン画面に移る(): void
    {
        $this->draft();

        $this->get(route('drafts.index'))->assertRedirect(route('login'));
    }

    // ---- 削除 ----

    public function test_下書きを削除すると消えて下書き一覧に戻る(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->user)
            ->from(route('drafts.index'))
            ->delete(route('posts.destroy', $draft))
            ->assertRedirect(route('drafts.index'));

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_他人の下書きは削除できず403になり下書きは残る(): void
    {
        $draft = $this->draft();
        $other = User::factory()->create();

        $this->actingAs($other)
            ->delete(route('posts.destroy', $draft))
            ->assertForbidden();

        $this->assertDatabaseHas('posts', ['id' => $draft->id]);
    }

    public function test_未ログインでは下書きを削除できずログイン画面に移る(): void
    {
        $draft = $this->draft();

        $this->delete(route('posts.destroy', $draft))->assertRedirect(route('login'));

        $this->assertDatabaseHas('posts', ['id' => $draft->id]);
    }
}
