<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftTagTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    private Tag $laravel;

    private Tag $daily;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create(['name' => 'はるか']);
        $this->laravel = Tag::create(['name' => 'Laravel']);
        $this->daily = Tag::create(['name' => '日常']);
    }

    private function saveDraft(array $overrides = [])
    {
        return $this->actingAs($this->user)
            ->from(route('posts.index'))
            ->post(route('posts.store'), array_merge([
                'action' => 'draft',
                'title' => 'タグ付きの下書き',
                'category_id' => $this->category->id,
                'content' => '本文',
                'tag_ids' => [$this->laravel->id, $this->daily->id],
            ], $overrides));
    }

    public function test_下書きにもタグを付けて保存できる(): void
    {
        $this->saveDraft()->assertRedirect(route('drafts.index'));

        $this->assertSame(['Laravel', '日常'], Post::first()->tags->pluck('name')->all());
    }

    public function test_下書きのタグが正しくないと保存されず日本語のエラーになる(): void
    {
        $this->saveDraft(['tag_ids' => [9999]])
            ->assertSessionHasErrors(['tag_ids.0' => '選んだタグが正しくありません。']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_タイトルも本文も空の下書きはタグだけでは保存できない(): void
    {
        $this->saveDraft(['title' => '', 'content' => ''])
            ->assertSessionHasErrors(['title' => 'タイトルか本文を入力してください。']);

        $this->assertDatabaseCount('post_tag', 0);
    }

    public function test_タグを付けた下書きを公開するとタグが保たれる(): void
    {
        $this->saveDraft();
        $draft = Post::first();

        $this->actingAs($this->user)
            ->put(route('posts.update', $draft), [
                'action' => 'publish',
                'title' => 'タグ付きの下書き',
                'category_id' => $this->category->id,
                'content' => '本文',
                'tag_ids' => [$this->laravel->id, $this->daily->id],
            ])
            ->assertRedirect(route('posts.index'));

        $post = $draft->fresh();
        $this->assertSame(Post::STATUS_PUBLISHED, $post->status);
        $this->assertSame(['Laravel', '日常'], $post->tags()->pluck('name')->all());
        $this->assertFalse($post->isEdited());
    }

    public function test_下書きのタグを付け替えて公開しても編集済みは出ない(): void
    {
        $this->saveDraft();
        $draft = Post::first();

        $this->travel(1)->hours();
        $this->actingAs($this->user)
            ->put(route('posts.update', $draft), [
                'action' => 'publish',
                'title' => 'タグ付きの下書き',
                'category_id' => $this->category->id,
                'content' => '本文',
                'tag_ids' => [$this->laravel->id],
            ]);

        $post = $draft->fresh();
        $this->assertSame(['Laravel'], $post->tags()->pluck('name')->all());
        $this->assertFalse($post->isEdited());
    }

    public function test_下書きの編集画面には付けたタグにチェックが入る(): void
    {
        $this->saveDraft(['tag_ids' => [$this->daily->id]]);
        $draft = Post::first();

        $this->actingAs($this->user)
            ->get(route('posts.edit', $draft))
            ->assertSee('value="'.$this->daily->id.'" checked', false)
            ->assertDontSee('value="'.$this->laravel->id.'" checked', false);
    }

    public function test_タグで絞り込むと下書きは本人にも他人にも出ない(): void
    {
        $other = User::factory()->create();
        $this->saveDraft();
        Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '公開ポスト',
            'content' => '本文',
        ])->tags()->attach($this->laravel);

        foreach ([$this->user, $other] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('tags.show', $this->laravel))
                ->assertOk()
                ->assertSee('公開ポスト')
                ->assertDontSee('タグ付きの下書き');
        }
    }

    public function test_下書きにしかないタグで絞り込むとポストはありませんと出る(): void
    {
        $this->saveDraft(['tag_ids' => [$this->daily->id]]);

        $this->actingAs($this->user)
            ->get(route('tags.show', $this->daily))
            ->assertSee('このタグのポストはありません。')
            ->assertDontSee('タグ付きの下書き');
    }

    public function test_下書きを公開するとタグの絞り込みに出る(): void
    {
        $this->saveDraft(['tag_ids' => [$this->daily->id]]);
        $draft = Post::first();

        $this->actingAs($this->user)
            ->put(route('posts.update', $draft), [
                'action' => 'publish',
                'title' => 'タグ付きの下書き',
                'category_id' => $this->category->id,
                'content' => '本文',
                'tag_ids' => [$this->daily->id],
            ]);

        $this->actingAs($this->user)
            ->get(route('tags.show', $this->daily))
            ->assertSee('タグ付きの下書き');
    }

    public function test_タグの付いた下書きを削除してもタグは残る(): void
    {
        $this->saveDraft();
        $draft = Post::first();

        $this->actingAs($this->user)->delete(route('posts.destroy', $draft))->assertRedirect(route('drafts.index'));

        $this->assertDatabaseCount('post_tag', 0);
        $this->assertDatabaseCount('tags', 2);
    }
}
