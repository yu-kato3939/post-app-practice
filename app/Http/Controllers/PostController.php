<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PostController extends Controller
{
    public function index()
    {
        // タイムラインに出すポスト一覧（新しい順）と、投稿フォームの選択肢を取得して表示する
        $posts = Post::timeline()->get();
        $categories = Category::orderBy('id')->get();
        $tags = Tag::orderBy('id')->get();
        // 絞り込み画面と同じビューを使う。タイムラインでは絞り込むタグがない
        $tag = null;

        return view('posts.index', compact('posts', 'categories', 'tags', 'tag'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatePost($request);

        DB::transaction(function () use ($request, $validated) {
            // 投稿者はリクエストの値ではなく、ログイン中のユーザーから決める
            $post = $request->user()->posts()->create(Arr::except($validated, 'tag_ids'));
            $post->tags()->sync($validated['tag_ids'] ?? []);
        });

        return redirect()->route('posts.index');
    }

    public function show(Post $post)
    {
        $post->load(['user', 'category', 'tags']);

        // 新しい順。同時刻のものが入れ替わらないよう id の降順も使う
        $replies = $post->replies()->with('user')->latest()->latest('id')->get();

        return view('posts.show', compact('post', 'replies'));
    }

    public function edit(Post $post)
    {
        $this->authorize('update', $post);

        $post->load('tags');
        $categories = Category::orderBy('id')->get();
        $tags = Tag::orderBy('id')->get();

        return view('posts.edit', compact('post', 'categories', 'tags'));
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);

        $validated = $this->validatePost($request);

        DB::transaction(function () use ($post, $validated) {
            $post->update(Arr::except($validated, 'tag_ids'));
            $changes = $post->tags()->sync($validated['tag_ids'] ?? []);

            // 紐づけの変更だけでは updated_at が動かないので、「編集済み」が出るよう進める
            if ($changes['attached'] || $changes['detached']) {
                $post->touch();
            }
        });

        return redirect()->route('posts.index');
    }

    public function destroy(Post $post)
    {
        // 投稿者本人かを確かめてからポストを削除し、タイムラインへ戻る
        $this->authorize('delete', $post);

        $post->delete();

        return redirect()->route('posts.index');
    }

    /**
     * 新規作成と更新で共通の入力チェック。
     */
    private function validatePost(Request $request): array
    {
        // ブラウザは改行を CRLF（2 文字）で送る。画面の文字数と合わせるため LF（1 文字）にそろえる
        if (is_string($request->input('content'))) {
            $request->merge([
                'content' => str_replace("\r\n", "\n", $request->input('content')),
            ]);
        }

        return $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:140',
            'category_id' => 'required|exists:categories,id',
            'tag_ids' => 'nullable|array|max:5',
            'tag_ids.*' => 'bail|required|integer|distinct|exists:tags,id',
        ], [
            'content.required' => '本文を入力してください。',
            'content.max' => '本文は140文字以内で入力してください。',
            'tag_ids.array' => '選んだタグが正しくありません。',
            'tag_ids.max' => 'タグは5つまで選べます。',
            'tag_ids.*.required' => '選んだタグが正しくありません。',
            'tag_ids.*.distinct' => '選んだタグが正しくありません。',
            'tag_ids.*.integer' => '選んだタグが正しくありません。',
            'tag_ids.*.exists' => '選んだタグが正しくありません。',
        ]);
    }
}
