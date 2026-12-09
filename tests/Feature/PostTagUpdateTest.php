<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\Reply;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostTagUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    private Post $post;

    /** @var array<string, Tag> */
    private array $tags;

    protected function setUp(): void
    {
        parent::setUp();

        // 作成と編集が同じ秒に収まると updated_at が動かないので、時刻を固定して進める
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);

        foreach (['Laravel', 'テスト', '日常', '失敗談', '勉強会'] as $name) {
            $this->tags[$name] = Tag::create(['name' => $name]);
        }

        $this->post = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '元のタイトル',
            'content' => '元の本文',
        ]);
        $this->post->tags()->attach($this->tags['Laravel']);

        $this->travel(1)->minutes();
    }

    /**
     * 何も指定しなければ、今の内容のまま送る。
     * ブラウザはチェックが 1 つもないと tag_ids 自体を送らないので、null を渡した項目は送らない。
     */
    private function update(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.edit', $this->post))
            ->put(route('posts.update', $this->post), array_filter(array_merge([
                'title' => '元のタイトル',
                'category_id' => $this->category->id,
                'content' => '元の本文',
                'tag_ids' => [$this->tags['Laravel']->id],
            ], $overrides), fn ($value) => $value !== null));
    }

    private function tagNames(): array
    {
        return $this->post->tags()->pluck('name')->all();
    }

    private function allTagIds(): array
    {
        return array_values(array_map(fn (Tag $tag) => $tag->id, $this->tags));
    }

    private function checkbox(string $name, bool $checked): string
    {
        return 'name="tag_ids[]" value="'.$this->tags[$name]->id.'" '.($checked ? 'checked' : '').'>';
    }

    // ---- 表示 ----

    public function test_編集画面を開くと今のタグにだけチェックが入っている(): void
    {
        $this->actingAs($this->user)
            ->get(route('posts.edit', $this->post))
            ->assertSee($this->checkbox('Laravel', true), false)
            ->assertSee($this->checkbox('テスト', false), false);
    }

    // ---- 保存 ----

    public function test_チェックを足したり外したりして更新するとそのとおりに変わる(): void
    {
        $this->update(['tag_ids' => [$this->tags['テスト']->id, $this->tags['日常']->id]])
            ->assertRedirect(route('posts.index'));

        $this->assertSame(['テスト', '日常'], $this->tagNames());
    }

    public function test_チェックを全部外して更新するとタグなしになる(): void
    {
        $this->update(['tag_ids' => null])->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('post_tag', 0);
    }

    // ---- 入力チェック ----

    public function test_用意されていないタグを送るとエラーになりタグは変わらない(): void
    {
        $this->update(['tag_ids' => [9999]])
            ->assertRedirect(route('posts.edit', $this->post))
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_tag_idsに空の要素があるとエラーになりタグは変わらない(): void
    {
        $this->update(['tag_ids' => ['']])
            ->assertRedirect(route('posts.edit', $this->post))
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertSame(['Laravel'], $this->tagNames());
        $this->assertDatabaseCount('post_tag', 1);
    }

    public function test_同じタグを重ねて送るとエラーになりタグは変わらない(): void
    {
        $id = $this->tags['テスト']->id;

        $this->update(['tag_ids' => [$id, $id]])
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_タグを6つ送るとエラーになりタグは変わらない(): void
    {
        $sixth = Tag::create(['name' => '六つ目']);

        $this->update(['tag_ids' => [...$this->allTagIds(), $sixth->id]])
            ->assertRedirect(route('posts.edit', $this->post))
            ->assertSessionHasErrors(['tag_ids' => 'タグは5つまで選べます。']);

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_タグのエラーメッセージは編集画面に出る(): void
    {
        $this->followingRedirects()
            ->update(['tag_ids' => 'abc'])
            ->assertOk()
            ->assertSee('選んだタグが正しくありません。');
    }

    public function test_入力エラーで戻るとチェックは残り保存済みのタグは変わらない(): void
    {
        $this->followingRedirects()
            ->update(['content' => '', 'tag_ids' => [$this->tags['テスト']->id]])
            ->assertSee($this->checkbox('テスト', true), false)
            ->assertSee($this->checkbox('Laravel', false), false);

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_全部外して入力エラーで戻ると全部外れたままになる(): void
    {
        $this->followingRedirects()
            ->update(['content' => '', 'tag_ids' => null])
            ->assertSee($this->checkbox('Laravel', false), false);

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_タグを5つ選んで本文140字なら更新できる(): void
    {
        $this->update(['content' => str_repeat('あ', 140), 'tag_ids' => $this->allTagIds()])
            ->assertRedirect(route('posts.index'));

        $this->assertSame(str_repeat('あ', 140), $this->post->fresh()->content);
        $this->assertDatabaseCount('post_tag', 5);
    }

    public function test_タグを5つ選んでも本文141字は更新されない(): void
    {
        $this->update(['content' => str_repeat('あ', 141), 'tag_ids' => $this->allTagIds()])
            ->assertSessionHasErrors(['content' => '本文は140文字以内で入力してください。']);

        $this->assertSame('元の本文', $this->post->fresh()->content);
        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_改行を含む140字は_crl_fで送られても更新できる(): void
    {
        $content = str_repeat('あ', 70)."\r\n".str_repeat('い', 69);

        $this->update(['content' => $content, 'tag_ids' => $this->allTagIds()])
            ->assertRedirect(route('posts.index'));

        $this->assertSame(
            str_repeat('あ', 70)."\n".str_repeat('い', 69),
            $this->post->fresh()->content
        );
    }

    // ---- 認可 ----

    public function test_他人は編集画面を開けない(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('posts.edit', $this->post))
            ->assertForbidden();
    }

    public function test_他人は更新できずタグは変わらない(): void
    {
        $this->update(['tag_ids' => [$this->tags['テスト']->id]], User::factory()->create())
            ->assertForbidden();

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    public function test_未ログインでは更新できずタグは変わらない(): void
    {
        $this->put(route('posts.update', $this->post), [
            'title' => '元のタイトル',
            'category_id' => $this->category->id,
            'content' => '元の本文',
            'tag_ids' => [$this->tags['テスト']->id],
        ])->assertRedirect(route('login'));

        $this->assertSame(['Laravel'], $this->tagNames());
    }

    // ---- 編集済み ----

    public function test_何も変えずに更新すると編集済みは出ない(): void
    {
        $this->update()->assertRedirect(route('posts.index'));

        $this->assertFalse($this->post->fresh()->isEdited());
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertDontSee('編集済み');
    }

    public function test_タグを足すだけの更新でも編集済みが出る(): void
    {
        $this->update(['tag_ids' => [$this->tags['Laravel']->id, $this->tags['テスト']->id]]);

        $this->assertTrue($this->post->fresh()->isEdited());
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('編集済み');
    }

    public function test_タグを外すだけの更新でも編集済みが出る(): void
    {
        $this->update(['tag_ids' => null]);

        $this->assertTrue($this->post->fresh()->isEdited());
    }

    // ---- 既存の動き ----

    public function test_タグを変えてもいいねとリプライは残る(): void
    {
        Like::create(['post_id' => $this->post->id, 'user_id' => $this->user->id]);
        Reply::create(['post_id' => $this->post->id, 'user_id' => $this->user->id, 'content' => 'リプライ本文']);

        $this->update(['tag_ids' => [$this->tags['テスト']->id]]);

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $this->post->id, 'user_id' => $this->user->id]);
        $this->assertDatabaseCount('replies', 1);
        $this->actingAs($this->user)
            ->get(route('posts.index'))
            ->assertSee('aria-pressed="true"', false);
    }
}
