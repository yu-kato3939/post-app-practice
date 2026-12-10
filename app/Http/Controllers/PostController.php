<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PostController extends Controller
{
    public function index(Request $request)
    {
        // q[]=a のように配列で来ても落ちないよう、文字列でなければ空欄と同じにする
        $keyword = is_string($request->query('q')) ? $request->query('q') : '';

        // validate() は失敗すると前の画面へ戻るが、長すぎるときはこの URL のままタイムラインを出したい。
        // $errors を差し替えると投稿フォームのエラーが消えるので、検索のエラーは別の変数で渡す
        $searchError = Validator::make(
            ['q' => $keyword],
            ['q' => 'max:100'],
            ['q.max' => 'キーワードは100文字以内で入力してください。'],
        )->errors()->first('q');

        // 不正な文字コードでは preg_split が false を返すので、言葉なしとして扱う
        $words = $searchError ? [] : (preg_split('/[\s　]+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        // キーワード「0」も検索するので、真偽値ではなく件数で見る
        $isSearch = count($words) > 0;

        // タイムラインに出すポスト一覧（新しい順）と、投稿フォームの選択肢を取得して表示する
        $posts = Post::timeline()->get();

        if ($isSearch) {
            $posts = $posts->filter(fn (Post $post) => $post->matchesKeywords($words));
        }

        $categories = Category::orderBy('id')->get();
        $tags = Tag::orderBy('id')->get();
        // 絞り込み画面と同じビューを使う。タイムラインでは絞り込むタグがない
        $tag = null;

        return view('posts.index', compact('posts', 'categories', 'tags', 'tag', 'keyword', 'isSearch', 'searchError'));
    }

    public function drafts(Request $request)
    {
        // 本人の下書きだけを、最後に保存した順に出す。同時刻のものが入れ替わらないよう id の降順も使う
        $drafts = Post::drafts()
            ->where('user_id', $request->user()->id)
            ->with('category')
            ->latest('updated_at')->latest('id')
            ->get();

        return view('posts.drafts', compact('drafts'));
    }

    public function store(Request $request)
    {
        // 「ポストする」ボタンは action を送らないので、何も来なければ今までどおり公開する
        $isDraft = $request->input('action') === 'draft';

        $validated = $this->validatePost($request, $isDraft);

        DB::transaction(function () use ($request, $validated, $isDraft) {
            // 投稿者はリクエストの値ではなく、ログイン中のユーザーから決める
            $post = $request->user()->posts()->create([
                ...Arr::except($validated, 'tag_ids'),
                'status' => $isDraft ? Post::STATUS_DRAFT : Post::STATUS_PUBLISHED,
            ]);
            $post->tags()->sync($validated['tag_ids'] ?? []);
        });

        return redirect()->route($isDraft ? 'drafts.index' : 'posts.index');
    }

    public function show(Post $post)
    {
        $this->authorize('view', $post);

        // 下書きを見られるのは本人だけ。詳細ページは無く、編集画面に移す
        if ($post->isDraft()) {
            return redirect()->route('posts.edit', $post);
        }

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

        $action = $request->input('action');

        if (! $post->isDraft() && $action === 'draft') {
            // 公開したポストは下書きに戻せない。内容も変えない
            abort(403);
        }

        // 下書きでは「公開する」を押したときだけ公開する。action が無い・不明なら下書きのままにして、誤って公開しない
        $publish = $post->isDraft() && $action === 'publish';
        $saveAsDraft = $post->isDraft() && ! $publish;

        $validated = $this->validatePost($request, $saveAsDraft);

        DB::transaction(function () use ($post, $validated, $publish, $saveAsDraft) {
            $post->update(Arr::except($validated, 'tag_ids'));
            $changes = $post->tags()->sync($validated['tag_ids'] ?? []);

            if ($publish) {
                // 投稿日時は公開した日時にする。作成日時と更新日時を同じにして、公開だけでは「編集済み」を出さない。
                // 先に touch() などが走ると更新日時が進んでしまうので、保存はタグの付け替えのあとに行う
                $now = now();
                $post->forceFill([
                    'status' => Post::STATUS_PUBLISHED,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->save();
            } elseif ($saveAsDraft) {
                // 何も変えずに保存しても、最後に保存した日時は進める
                $post->touch();
            } elseif ($changes['attached'] || $changes['detached']) {
                // 紐づけの変更だけでは updated_at が動かないので、「編集済み」が出るよう進める
                $post->touch();
            }
        });

        return redirect()->route($saveAsDraft ? 'drafts.index' : 'posts.index');
    }

    public function destroy(Post $post)
    {
        // 投稿者本人かを確かめてからポストを削除する。下書きは下書き一覧、公開済みはタイムラインへ戻る
        $this->authorize('delete', $post);

        $wasDraft = $post->isDraft();

        $post->delete();

        return redirect()->route($wasDraft ? 'drafts.index' : 'posts.index');
    }

    /**
     * 新規作成と更新で共通の入力チェック。下書き保存では、タイトルと本文はどちらか片方があればよい。
     */
    private function validatePost(Request $request, bool $asDraft = false): array
    {
        // ブラウザは改行を CRLF（2 文字）で送る。画面の文字数と合わせるため LF（1 文字）にそろえる
        if (is_string($request->input('content'))) {
            $request->merge([
                'content' => str_replace("\r\n", "\n", $request->input('content')),
            ]);
        }

        $validated = $request->validate([
            // 両方空のエラーが 2 回出ないよう、「どちらか」のチェックはタイトルにだけ付ける
            'title' => $asDraft ? 'required_without:content|nullable|string|max:255' : 'required|string|max:255',
            'content' => $asDraft ? 'nullable|string|max:140' : 'required|string|max:140',
            'category_id' => 'required|exists:categories,id',
            'tag_ids' => 'nullable|array|max:5',
            'tag_ids.*' => 'bail|required|integer|distinct|exists:tags,id',
        ], [
            'title.required' => 'タイトルを入力してください。',
            'title.required_without' => 'タイトルか本文を入力してください。',
            'title.max' => 'タイトルは255文字以内で入力してください。',
            'content.required' => '本文を入力してください。',
            'content.max' => '本文は140文字以内で入力してください。',
            'tag_ids.array' => '選んだタグが正しくありません。',
            'tag_ids.max' => 'タグは5つまで選べます。',
            'tag_ids.*.required' => '選んだタグが正しくありません。',
            'tag_ids.*.distinct' => '選んだタグが正しくありません。',
            'tag_ids.*.integer' => '選んだタグが正しくありません。',
            'tag_ids.*.exists' => '選んだタグが正しくありません。',
        ]);

        // 下書きでは空の項目が送られないことがある。PUT は丸ごと置き換えなので、無いものは空にする
        return $asDraft ? array_merge(['title' => null, 'content' => null], $validated) : $validated;
    }
}
