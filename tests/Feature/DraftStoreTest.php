<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftStoreTest extends TestCase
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

    private function saveDraft(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), array_merge([
                'action' => 'draft',
                'title' => '下書きのタイトル',
                'category_id' => $this->category->id,
                'content' => '下書きの本文',
            ], $overrides));
    }

    // ---- 保存 ----

    public function test_下書き保存を押すと下書きとして保存され下書き一覧に移る(): void
    {
        $this->saveDraft()->assertRedirect(route('drafts.index'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('posts', [
            'user_id' => $this->user->id,
            'title' => '下書きのタイトル',
            'content' => '下書きの本文',
            'status' => Post::STATUS_DRAFT,
        ]);
    }

    public function test_タイトルだけでも下書き保存できる(): void
    {
        $this->saveDraft(['content' => ''])->assertRedirect(route('drafts.index'));

        $this->assertDatabaseHas('posts', ['title' => '下書きのタイトル', 'content' => null, 'status' => Post::STATUS_DRAFT]);
    }

    public function test_本文だけでも下書き保存できる(): void
    {
        $this->saveDraft(['title' => ''])->assertRedirect(route('drafts.index'));

        $this->assertDatabaseHas('posts', ['title' => null, 'content' => '下書きの本文', 'status' => Post::STATUS_DRAFT]);
    }

    public function test_タイトルも本文も空だと保存されずエラーになる(): void
    {
        $this->saveDraft(['title' => '', 'content' => ''])
            ->assertRedirect(route('posts.index'))
            ->assertSessionHasErrors(['title' => 'タイトルか本文を入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_タイトルも本文も空のエラーは1回だけ出る(): void
    {
        // 両方の欄に同じメッセージを付けると 2 回出てしまうので、タイトルの下にだけ出す
        $this->saveDraft(['title' => '', 'content' => ''])
            ->assertSessionHasErrors('title')
            ->assertSessionDoesntHaveErrors('content');
    }

    public function test_空白だけのタイトルと本文は空として扱われ保存されない(): void
    {
        $this->saveDraft(['title' => '   ', 'content' => "  \n  "])
            ->assertSessionHasErrors(['title' => 'タイトルか本文を入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    // ---- 文字数・トピック ----

    public function test_タイトル255字と本文140字は下書き保存できる(): void
    {
        $this->saveDraft(['title' => str_repeat('あ', 255), 'content' => str_repeat('い', 140)])
            ->assertRedirect(route('drafts.index'));

        $this->assertDatabaseCount('posts', 1);
    }

    public function test_タイトル256字だと下書き保存できずエラーになる(): void
    {
        $this->saveDraft(['title' => str_repeat('あ', 256)])
            ->assertSessionHasErrors(['title' => 'タイトルは255文字以内で入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_本文141字だと下書き保存できずエラーになる(): void
    {
        $this->saveDraft(['content' => str_repeat('い', 141)])
            ->assertSessionHasErrors(['content' => '本文は140文字以内で入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_ブラウザが改行をcrlfで送っても画面上140字なら下書き保存でき保存は改行1字になる(): void
    {
        $content = str_repeat('あ', 69)."\r\n".str_repeat('い', 70);

        $this->saveDraft(['content' => $content])->assertRedirect(route('drafts.index'));

        $this->assertSame(str_repeat('あ', 69)."\n".str_repeat('い', 70), Post::first()->content);
    }

    public function test_存在しないトピックでは下書き保存できない(): void
    {
        $this->saveDraft(['category_id' => 9999])->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_トピックが無いと下書き保存できない(): void
    {
        $this->saveDraft(['category_id' => ''])->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_入力エラーになると入力した内容が残る(): void
    {
        $this->saveDraft(['title' => 'のこる題', 'content' => str_repeat('い', 141)])
            ->assertSessionHasInput('title', 'のこる題');
    }

    // ---- 画面 ----

    public function test_投稿フォームでポストするの隣に必須チェックを通さない下書き保存がある(): void
    {
        // タイトル欄で Enter を押すと先頭の送信ボタンが使われるので、ポストするが先でなければならない
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['ポストする', 'name="action" value="draft" formnovalidate', '下書き保存'], false);
    }

    public function test_ポストするはactionを送らず今までどおりすぐ公開される(): void
    {
        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), ['title' => 'T', 'category_id' => $this->category->id, 'content' => 'C'])
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseHas('posts', ['title' => 'T', 'status' => Post::STATUS_PUBLISHED]);
    }

    public function test_ポストするでタイトルが空だと日本語のエラーになりポストは増えない(): void
    {
        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), ['title' => '', 'category_id' => $this->category->id, 'content' => 'C'])
            ->assertSessionHasErrors(['title' => 'タイトルを入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_ポストするでタイトル256字だと日本語のエラーになる(): void
    {
        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), ['title' => str_repeat('あ', 256), 'category_id' => $this->category->id, 'content' => 'C'])
            ->assertSessionHasErrors(['title' => 'タイトルは255文字以内で入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_ポストするでタイトルも本文も空なら下書きと違い両方のエラーになる(): void
    {
        $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), ['title' => '', 'category_id' => $this->category->id, 'content' => ''])
            ->assertSessionHasErrors(['title' => 'タイトルを入力してください。', 'content' => '本文を入力してください。']);

        $this->assertDatabaseCount('posts', 0);
    }

    // ---- 認可 ----

    public function test_未ログインでは下書き保存できずログイン画面に移る(): void
    {
        $this->post(route('posts.store'), ['action' => 'draft', 'title' => 'T', 'category_id' => $this->category->id])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_投稿者はログイン中の本人になりuser_idやstatusを送っても変えられない(): void
    {
        $other = User::factory()->create();

        $this->saveDraft(['user_id' => $other->id, 'status' => Post::STATUS_PUBLISHED]);

        $this->assertDatabaseHas('posts', ['user_id' => $this->user->id, 'status' => Post::STATUS_DRAFT]);
    }
}
