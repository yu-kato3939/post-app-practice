<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Tag;

class TagController extends Controller
{
    public function show(Tag $tag)
    {
        // 結合すると created_at がどのテーブルのものか曖昧になるので whereHas で絞る
        $posts = Post::timeline()
            ->whereHas('tags', fn ($query) => $query->where('tags.id', $tag->id))
            ->get();

        // タグの絞り込みと検索は組み合わせない
        $isSearch = false;

        return view('posts.index', compact('posts', 'tag', 'isSearch'));
    }
}
