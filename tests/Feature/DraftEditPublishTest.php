<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftEditPublishTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    private Post $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        // created_at は fillable ではないので、過去の日時で作るには unguarded が要る
        $this->draft = Post::unguarded(fn () => Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '書きかけのタイトル',
            'content' => '書きかけの本文',
            'status' => Post::STATUS_DRAFT,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]));
    }

    private function update(string $action, array $overrides = [], ?User $as = null, ?Post $post = null)
    {
        $post ??= $this->draft;

        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), array_merge([
                'action' => $action,
                'title' => '直したタイトル',
                'category_id' => $this->category->id,
                'content' => '直した本文',
            ], $overrides));
    }

    // ---- 編集画面 ----

    public function test_下書きの編集画面には保存した内容が入り下書き保存_公開する_キャンセルが出る(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.edit', $this->draft))
            ->assertOk()
            ->assertSee('value="書きかけのタイトル"', false)
            ->assertSee('書きかけの本文')
            ->assertSee('下書き保存')
            ->assertSee('公開する')
            ->assertSee('キャンセル')
            ->assertSee('href="'.route('drafts.index').'"', false)
            ->assertDontSee('>更新<', false);
    }

    public function test_下書きの編集画面ではタイトルと本文に必須チェックを付けないが公開済みでは付く(): void
    {
        // 下書きは空でも保存できる。トピックは下書きでも必須なので、確かめるのはタイトルと本文だけ
        $this->actingAs($this->user)
            ->get(route('posts.edit', $this->draft))
            ->assertDontSee('name="title" value="書きかけのタイトル" required', false)
            ->assertDontSee('name="content" required', false);

        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開済み',
            'content' => '本文',
        ]);

        $this->actingAs($this->user)
            ->get(route('posts.edit', $published))
            ->assertSee('name="title" value="公開済み" required', false)
            ->assertSee('name="content" required', false);
    }

    public function test_本人が下書きの詳細ページを開くと編集画面に移る(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.show', $this->draft))
            ->assertRedirect(route('posts.edit', $this->draft));
    }

    // ---- 下書き保存 ----

    public function test_下書きを直して下書き保存すると下書きのまま内容が変わり下書き一覧に移る(): void
    {
        $this->update('draft')->assertRedirect(route('drafts.index'));

        $this->assertDatabaseHas('posts', [
            'id' => $this->draft->id,
            'title' => '直したタイトル',
            'content' => '直した本文',
            'status' => Post::STATUS_DRAFT,
        ]);
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_下書き保存ではタイトルか本文のどちらかを空にしても保存できる(): void
    {
        $this->update('draft', ['title' => ''])->assertRedirect(route('drafts.index'));

        $this->assertNull($this->draft->fresh()->title);
        $this->assertSame('直した本文', $this->draft->fresh()->content);
    }

    public function test_下書き保存でタイトルも本文も空だとエラーになり内容は変わらない(): void
    {
        $this->update('draft', ['title' => '', 'content' => ''])
            ->assertRedirect(route('posts.edit', $this->draft))
            ->assertSessionHasErrors(['title' => 'タイトルか本文を入力してください。']);

        $this->assertSame('書きかけのタイトル', $this->draft->fresh()->title);
        $this->assertSame('書きかけの本文', $this->draft->fresh()->content);
    }

    public function test_何も変えずに下書き保存しても最後に保存した日時は進む(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->update('draft', ['title' => '書きかけのタイトル', 'content' => '書きかけの本文']);

        $this->assertTrue($this->draft->fresh()->updated_at->equalTo(now()));
    }

    public function test_actionが無い下書きの更新は公開せず下書き保存になる(): void
    {
        // 誤って公開しないよう、公開は公開するボタンを押したときだけ
        $this->actingAs($this->user)
            ->put(route('posts.update', $this->draft), [
                'title' => '直したタイトル', 'category_id' => $this->category->id, 'content' => '直した本文',
            ])
            ->assertRedirect(route('drafts.index'));

        $this->assertSame(Post::STATUS_DRAFT, $this->draft->fresh()->status);
    }

    public function test_キャンセルは更新を送らないので内容は変わらない(): void
    {
        // キャンセルは下書き一覧へのリンクなので、内容が変わらず下書きのまま残る
        $this->actingAs($this->user)->get(route('drafts.index'))->assertOk();

        $this->assertSame('書きかけのタイトル', $this->draft->fresh()->title);
        $this->assertSame(Post::STATUS_DRAFT, $this->draft->fresh()->status);
    }

    // ---- 公開 ----

    public function test_公開するとその内容で公開されタイムラインに移り下書き一覧から消える(): void
    {
        $this->update('publish')->assertRedirect(route('posts.index'));

        $this->assertDatabaseHas('posts', [
            'id' => $this->draft->id,
            'title' => '直したタイトル',
            'content' => '直した本文',
            'status' => Post::STATUS_PUBLISHED,
        ]);
        $this->actingAs($this->user)->get(route('drafts.index'))->assertSee('下書きはありません。');
        $this->actingAs($this->user)->get(route('posts.index'))->assertSee('直したタイトル');
    }

    public function test_公開するとタイトルが空なら日本語のエラーになり下書きのまま変わらない(): void
    {
        $this->update('publish', ['title' => ''])
            ->assertRedirect(route('posts.edit', $this->draft))
            ->assertSessionHasErrors(['title' => 'タイトルを入力してください。']);

        $this->assertSame(Post::STATUS_DRAFT, $this->draft->fresh()->status);
        $this->assertSame('書きかけのタイトル', $this->draft->fresh()->title);
    }

    public function test_公開すると本文が空ならエラーになり下書きのまま変わらない(): void
    {
        $this->update('publish', ['content' => ''])
            ->assertSessionHasErrors(['content' => '本文を入力してください。']);

        $this->assertSame(Post::STATUS_DRAFT, $this->draft->fresh()->status);
        $this->assertSame('書きかけの本文', $this->draft->fresh()->content);
    }

    public function test_公開のチェックは今のポスト作成と同じで本文141字は公開できない(): void
    {
        $this->update('publish', ['content' => str_repeat('あ', 141)])
            ->assertSessionHasErrors(['content' => '本文は140文字以内で入力してください。']);

        $this->update('publish', ['content' => str_repeat('あ', 140)])
            ->assertRedirect(route('posts.index'));
    }

    // ---- 投稿日時と編集済み ----

    public function test_以前に保存した下書きを公開すると投稿日時は公開した日時になりタイムラインの一番上に出る(): void
    {
        $this->travelTo(now()->startOfSecond());
        Post::unguarded(fn () => Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '先に公開されたポスト',
            'content' => '本文',
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]));

        $this->update('publish');

        $this->assertTrue($this->draft->fresh()->created_at->equalTo(now()));
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['直したタイトル', '先に公開されたポスト']);
    }

    public function test_下書きを何度か保存し直してから公開しても編集済みは出ない(): void
    {
        $this->update('draft', ['title' => '1回目']);
        $this->travel(1)->minutes();
        $this->update('draft', ['title' => '2回目']);
        $this->travel(1)->minutes();
        $this->update('publish', ['title' => '公開するタイトル']);

        $post = $this->draft->fresh();
        $this->assertFalse($post->isEdited());
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('公開するタイトル')
            ->assertDontSee('編集済み');
    }

    public function test_下書きから公開したポストを後で編集すると編集済みが出て投稿日時は変わらない(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->update('publish');
        $publishedAt = $this->draft->fresh()->created_at;

        $this->travel(1)->hours();
        // 公開済みの編集画面は今までどおり action を送らない
        $this->actingAs($this->user)
            ->put(route('posts.update', $this->draft), [
                'title' => '公開後に直した', 'category_id' => $this->category->id, 'content' => '本文',
            ])
            ->assertRedirect(route('posts.index'));

        $post = $this->draft->fresh();
        $this->assertTrue($post->isEdited());
        $this->assertTrue($post->created_at->equalTo($publishedAt));
        $this->actingAs($this->user)->get(route('posts.index'))->assertSee('編集済み');
    }

    // ---- 公開済みを下書きに戻す操作 ----

    public function test_公開済みポストに下書き保存を送ると403になり公開のまま内容も変わらない(): void
    {
        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開済み',
            'content' => '公開済みの本文',
        ]);

        $this->update('draft', [], null, $published)->assertForbidden();

        $this->assertSame(Post::STATUS_PUBLISHED, $published->fresh()->status);
        $this->assertSame('公開済み', $published->fresh()->title);
        $this->assertSame('公開済みの本文', $published->fresh()->content);
    }

    public function test_公開済みの編集画面は今までどおり更新とキャンセルで下書き保存と公開するは出ない(): void
    {
        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開済み',
            'content' => '公開済みの本文',
        ]);

        $this->actingAs($this->user)
            ->get(route('posts.edit', $published))
            ->assertSee('>更新<', false)
            ->assertSee('キャンセル')
            ->assertSee('href="'.route('posts.index').'"', false)
            ->assertDontSee('下書き保存')
            ->assertDontSee('公開する');
    }

    public function test_公開済みポストの更新とキャンセルと削除は今までどおりタイムラインに戻る(): void
    {
        $published = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開済み',
            'content' => '公開済みの本文',
        ]);

        $this->actingAs($this->user)
            ->put(route('posts.update', $published), [
                'title' => '更新後', 'category_id' => $this->category->id, 'content' => '本文',
            ])
            ->assertRedirect(route('posts.index'));

        $this->actingAs($this->user)
            ->delete(route('posts.destroy', $published))
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseMissing('posts', ['id' => $published->id]);
    }
}
