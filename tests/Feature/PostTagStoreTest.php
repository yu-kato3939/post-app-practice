<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostTagStoreTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    /** @var array<string, Tag> */
    private array $tags;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);

        foreach (['Laravel', 'テスト', '日常', '失敗談', '勉強会'] as $name) {
            $this->tags[$name] = Tag::create(['name' => $name]);
        }
    }

    private function store(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), array_merge([
                'title' => '新しいタイトル',
                'category_id' => $this->category->id,
                'content' => '新しい本文',
            ], $overrides));
    }

    private function allTagIds(): array
    {
        return array_values(array_map(fn (Tag $tag) => $tag->id, $this->tags));
    }

    private function checkbox(string $name, bool $checked): string
    {
        return 'name="tag_ids[]" value="'.$this->tags[$name]->id.'" '.($checked ? 'checked' : '').'>';
    }

    // ---- 保存 ----

    public function test_タグを選んで投稿するとポストにそのタグが付く(): void
    {
        $this->store(['tag_ids' => [$this->tags['テスト']->id]])
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('post_tag', 1);
        $this->assertDatabaseHas('post_tag', [
            'post_id' => Post::firstOrFail()->id,
            'tag_id' => $this->tags['テスト']->id,
        ]);
    }

    public function test_タグを選ばずに投稿するとタグなしのポストになる(): void
    {
        $this->store()->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_5つ全部を選んで投稿すると5つ付き決まった順で取り出せる(): void
    {
        // 送る順に左右されないことを見るため、逆順で送る
        $this->store(['tag_ids' => array_reverse($this->allTagIds())])
            ->assertRedirect(route('posts.index'));

        $this->assertSame(
            ['Laravel', 'テスト', '日常', '失敗談', '勉強会'],
            Post::firstOrFail()->tags->pluck('name')->all()
        );
    }

    // ---- 入力チェック ----

    public function test_用意されていないタグを送るとエラーになり保存されない(): void
    {
        $this->store(['tag_ids' => [$this->tags['Laravel']->id, 9999]])
            ->assertRedirect(route('posts.index'))
            ->assertSessionHasErrors(['tag_ids.1' => '選んだタグが正しくありません。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_tag_idsに空の要素があるとエラーになり保存されない(): void
    {
        // ブラウザ以外から tag_ids[]= を送られても post_tag.tag_id が NULL にならないことを見る
        $this->store(['tag_ids' => ['']])
            ->assertRedirect(route('posts.index'))
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_同じタグを重ねて送るとエラーになり保存されない(): void
    {
        $id = $this->tags['Laravel']->id;

        $this->store(['tag_ids' => [$id, $id]])
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_タグを6つ送るとエラーになり保存されない(): void
    {
        // 5 つ（上限）は通るので、存在する 6 つ目を足して上限だけで落ちることを見る
        $sixth = Tag::create(['name' => '六つ目']);

        $this->store(['tag_ids' => [...$this->allTagIds(), $sixth->id]])
            ->assertRedirect(route('posts.index'))
            ->assertSessionHasErrors(['tag_ids' => 'タグは5つまで選べます。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_tag_idsが配列でないときも同じメッセージで落ちる(): void
    {
        $this->store(['tag_ids' => 'abc'])
            ->assertSessionHasErrors(['tag_ids' => '選んだタグが正しくありません。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_タグのエラーメッセージは戻った画面に出る(): void
    {
        $this->followingRedirects()
            ->store(['tag_ids' => [9999]])
            ->assertOk()
            ->assertSee('選んだタグが正しくありません。');
    }

    public function test_配列でないtag_idsで戻っても画面が表示される(): void
    {
        // 戻り先は送られた値を old() で読むので、配列でない値でも壊れないことを見る
        $this->followingRedirects()
            ->store(['tag_ids' => 'abc'])
            ->assertOk()
            ->assertSee('選んだタグが正しくありません。');
    }

    public function test_本文が空だとタグを選んでいても保存されずタグも付かない(): void
    {
        $this->store(['content' => '', 'tag_ids' => $this->allTagIds()])
            ->assertSessionHasErrors(['content' => '本文を入力してください。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_タイトルが空だとタグを選んでいても保存されない(): void
    {
        $this->store(['title' => '', 'tag_ids' => $this->allTagIds()])
            ->assertSessionHasErrors('title');

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_存在しないトピックだとタグを選んでいても保存されない(): void
    {
        $this->store(['category_id' => 9999, 'tag_ids' => $this->allTagIds()])
            ->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_タグを5つ選んで本文140字なら保存できる(): void
    {
        $this->store(['content' => str_repeat('あ', 140), 'tag_ids' => $this->allTagIds()])
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('post_tag', 5);
    }

    public function test_タグを5つ選んでも本文141字は保存されない(): void
    {
        $this->store(['content' => str_repeat('あ', 141), 'tag_ids' => $this->allTagIds()])
            ->assertSessionHasErrors(['content' => '本文は140文字以内で入力してください。']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_改行を含む140字は_crl_fで送られても保存できる(): void
    {
        $content = str_repeat('あ', 70)."\r\n".str_repeat('い', 69);

        $this->store(['content' => $content, 'tag_ids' => $this->allTagIds()])
            ->assertRedirect(route('posts.index'));

        $this->assertSame(
            str_repeat('あ', 70)."\n".str_repeat('い', 69),
            Post::firstOrFail()->content
        );
    }

    public function test_入力エラーで戻ると選んだチェックが残る(): void
    {
        $this->followingRedirects()
            ->store(['content' => '', 'tag_ids' => [$this->tags['日常']->id]])
            ->assertSee($this->checkbox('日常', true), false)
            ->assertSee($this->checkbox('Laravel', false), false);
    }

    // ---- 認可 ----

    public function test_未ログインでは投稿できずタグも付かない(): void
    {
        $this->post(route('posts.store'), [
            'title' => '新しいタイトル',
            'category_id' => $this->category->id,
            'content' => '新しい本文',
            'tag_ids' => $this->allTagIds(),
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_tag', 0);
    }
}
