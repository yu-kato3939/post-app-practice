<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index()
    {
        // タイムラインに出すポスト一覧（新しい順）とカテゴリ一覧を取得して表示する
        // 同時刻のポストが入れ替わらないよう id の降順も使う
        // いいねの数と、ログイン中の本人が押しているかは 1 回のクエリにまとめて取る（N+1 を避ける）
        $posts = Post::with(['user', 'category'])
            ->withCount('likes')
            ->withExists(['likes as liked_by_me' => fn ($query) => $query->where('user_id', auth()->id())])
            ->latest()->latest('id')->get();
        $categories = Category::orderBy('id')->get();

        return view('posts.index', compact('posts', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatePost($request);

        // 投稿者はリクエストの値ではなく、ログイン中のユーザーから決める
        $request->user()->posts()->create($validated);

        return redirect()->route('posts.index');
    }

    public function show(Post $post)
    {
        $post->load(['user', 'category']);

        // 新しい順。同時刻のものが入れ替わらないよう id の降順も使う
        $replies = $post->replies()->with('user')->latest()->latest('id')->get();

        return view('posts.show', compact('post', 'replies'));
    }

    public function edit(Post $post)
    {
        $this->authorize('update', $post);

        $categories = Category::orderBy('id')->get();

        return view('posts.edit', compact('post', 'categories'));
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);

        $post->update($this->validatePost($request));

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
        ], [
            'content.required' => '本文を入力してください。',
            'content.max' => '本文は140文字以内で入力してください。',
        ]);
    }
}
