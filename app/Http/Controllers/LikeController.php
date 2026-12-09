<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function store(Request $request, Post $post)
    {
        // 下書きには誰もいいねできない
        $this->authorize('interact', $post);

        // 押した状態でもう一度送られても増やさない（unique 制約に頼らず先に探す）
        $post->likes()->firstOrCreate(['user_id' => $request->user()->id]);

        return back();
    }

    public function destroy(Request $request, Post $post)
    {
        $this->authorize('interact', $post);

        // 押していないのに送られても何も起きない
        $post->likes()->where('user_id', $request->user()->id)->delete();

        return back();
    }
}
