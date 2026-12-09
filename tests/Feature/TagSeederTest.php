<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\TagSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// シーダー自体を確かめるクラスなので、ここだけは $this->seed() を使う
class TagSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // シーダーは created_at と updated_at に別々に now() を使うので、秒がずれないよう固定する
        $this->travelTo(now()->startOfSecond());

        $this->category = Category::create(['name' => '雑記']);
        $this->user = User::factory()->create();
    }

    public function test_5つのタグが決まった順で登録される(): void
    {
        $this->seed(TagSeeder::class);

        $this->assertSame(
            ['Laravel', 'テスト', '日常', '失敗談', '勉強会'],
            Tag::orderBy('id')->pluck('name')->all()
        );
    }

    public function test_2回実行してもタグは5つのままで既存のポストは変わらない(): void
    {
        $post = Post::create([
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'title' => '元のタイトル',
            'content' => '元の本文',
        ]);
        $this->travel(1)->minutes();

        $this->seed(TagSeeder::class);
        $this->seed(TagSeeder::class);

        $this->assertDatabaseCount('tags', 5);
        $this->assertDatabaseCount('post_tag', 0);
        $this->assertFalse($post->fresh()->isEdited());
    }

    public function test_練習用データでは決まった9件にだけタグが付き編集済みにならない(): void
    {
        $this->seed();

        $posts = Post::with('tags')->get();
        $tagged = $posts->filter(fn (Post $post) => $post->tags->isNotEmpty())
            ->mapWithKeys(fn (Post $post) => [$post->title => $post->tags->pluck('name')->all()])
            ->all();

        $this->assertEquals([
            'マイグレーションの向き' => ['Laravel'],
            'N+1にはまった' => ['Laravel', '失敗談'],
            'バリデーションの置き場所' => ['Laravel'],
            '今日の失敗' => ['失敗談'],
            '勉強会やります' => ['Laravel', '勉強会'],
            '猫が邪魔をする' => ['日常'],
            'テストを先に書いてみた' => ['テスト'],
            '夕焼けがすごかった' => ['日常'],
            '休憩宣言' => ['日常'],
        ], $tagged);
        // 練習用データには下書きも 2 件あるので、数えるのは公開ポストだけ
        $this->assertCount(25, $posts->where('status', Post::STATUS_PUBLISHED));
        $this->assertTrue($posts->every(fn (Post $post) => ! $post->isEdited()));
    }
}
