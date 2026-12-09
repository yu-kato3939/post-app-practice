<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// シーダー自体を確かめるクラスなので、ここだけは $this->seed() を使う
class DraftSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_練習用データでははるかとだいちに下書きが1件ずつあり他の25件は公開になる(): void
    {
        $this->seed();

        $haruka = User::where('email', 'usera@example.com')->first();
        $daichi = User::where('email', 'userb@example.com')->first();
        $drafts = Post::drafts()->get();

        $this->assertCount(2, $drafts);
        $this->assertEqualsCanonicalizing([$haruka->id, $daichi->id], $drafts->pluck('user_id')->all());
        $this->assertCount(25, Post::published()->get());
    }

    public function test_下書きは公開ポストの番号のあとに足されタグは付かず編集済みにならない(): void
    {
        $this->seed();

        $drafts = Post::drafts()->with('tags')->get();

        // 自動採番は RefreshDatabase で戻らないので、番号そのものでなく「公開 25 件より後」で確かめる
        $this->assertGreaterThan(Post::published()->max('id'), $drafts->min('id'));
        $this->assertTrue($drafts->every(fn (Post $draft) => $draft->tags->isEmpty()));
        $this->assertTrue($drafts->every(fn (Post $draft) => ! $draft->isEdited()));
    }

    public function test_練習用の下書きはタイトルだけと本文だけが1件ずつある(): void
    {
        $this->seed();

        $drafts = Post::drafts()->get();

        $this->assertCount(1, $drafts->filter(fn (Post $draft) => $draft->title !== null && $draft->content === null));
        $this->assertCount(1, $drafts->filter(fn (Post $draft) => $draft->title === null && $draft->content !== null));
    }

    public function test_練習用の下書きはタイムラインに出ず本人の下書き一覧にだけ出る(): void
    {
        $this->seed();

        $haruka = User::where('email', 'usera@example.com')->first();
        $daichi = User::where('email', 'userb@example.com')->first();

        $this->actingAs($haruka)->get(route('posts.index'))->assertDontSee('書きかけの話');
        $this->actingAs($haruka)->get(route('drafts.index'))->assertSee('書きかけの話')->assertDontSee('思いついたことをあとでまとめる。');
        $this->actingAs($daichi)->get(route('drafts.index'))->assertSee('思いついたことをあとでまとめる。')->assertDontSee('書きかけの話');
    }
}
