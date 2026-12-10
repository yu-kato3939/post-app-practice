<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ホーム / つぶやき投稿アプリ</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Hiragino Sans", "Noto Sans JP", sans-serif; background: #FFFFFF; color: #0F1419; font-feature-settings: "palt"; }
        a { text-decoration: none; color: inherit; }
        .col { max-width: 600px; margin: 0 auto; min-height: 100dvh; border-left: 1px solid #EFF1F4; border-right: 1px solid #EFF1F4; }
        .chrome { position: sticky; top: 0; z-index: 10; background: rgba(255, 255, 255, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid #EFF1F4; }
        .chrome-row { display: flex; justify-content: space-between; align-items: center; gap: 0.8rem; padding: 0.6rem 1rem; }
        .brand { display: flex; align-items: center; gap: 0.5rem; font-weight: 800; font-size: 1.05rem; letter-spacing: -0.02em; }
        .brand .mark { width: 28px; height: 28px; border-radius: 38%; background: linear-gradient(135deg, #FFB03A, #FF7A59); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; font-weight: 800; flex-shrink: 0; }
        .me { display: flex; align-items: center; gap: 0.7rem; min-width: 0; }
        .me .name { font-size: 0.8rem; color: #5B6570; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .logout-btn { background: #FFFFFF; color: #0F1419; border: 1px solid #D3D9DE; padding: 0.38rem 1rem; border-radius: 999px; font-size: 0.8rem; font-weight: 700; cursor: pointer; font-family: inherit; flex-shrink: 0; }
        .logout-btn:hover { background: #F7F8F9; }
        .logout-btn:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; }
        .page-title { padding: 0.55rem 1rem 0.7rem; font-weight: 800; font-size: 1.06rem; display: flex; gap: 0.8rem; }
        .page-title a:hover { text-decoration: underline; text-underline-offset: 3px; }
        .tags { display: flex; flex-wrap: wrap; gap: 0.6rem; margin-top: 0.3rem; }
        .tag { color: #2F5AA8; font-size: 0.85rem; font-weight: 600; }
        .tag:hover { text-decoration: underline; text-underline-offset: 3px; }
        .tag:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; border-radius: 4px; }
        .composer fieldset { border: none; }
        .composer legend { color: #5B6570; margin-bottom: 0.3rem; font-size: 0.8rem; font-weight: 700; }
        .composer .tag-option { display: inline-flex; align-items: center; gap: 0.3rem; margin: 0 0.9rem 0.2rem 0; color: #0F1419; font-weight: 600; cursor: pointer; }
        .post { display: flex; gap: 0.75rem; padding: 0.9rem 1rem; border-bottom: 1px solid #EFF1F4; }
        .post:hover { background: #F7F8F9; }
        .avatar { width: 44px; height: 44px; border-radius: 999px; flex-shrink: 0; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.1rem; }
        .post-body { flex: 1; min-width: 0; }
        .post-head { display: flex; align-items: baseline; gap: 0.3rem; flex-wrap: wrap; }
        .post-head .name { font-weight: 700; font-size: 0.94rem; }
        .post-head .time { color: #5B6570; font-size: 0.82rem; font-variant-numeric: tabular-nums; }
        .post-head .time::before { content: "・"; margin-right: 0.05rem; color: #98A1A8; }
        .post-head .edited { color: #5B6570; font-size: 0.75rem; }
        .topic { margin-left: auto; border-radius: 999px; padding: 0.1rem 0.6rem; font-size: 0.7rem; font-weight: 700; }
        .post-title { font-weight: 700; font-size: 0.96rem; margin: 0.28rem 0 0.06rem; }
        .post-text { font-size: 0.94rem; line-height: 1.7; color: #0F1419; overflow-wrap: anywhere; }
        .post-actions { display: flex; gap: 1.2rem; margin-top: 0.5rem; }
        .post-actions a, .post-actions button { background: none; border: none; padding: 0; color: #5B6570; font-size: 0.8rem; font-weight: 600; cursor: pointer; font-family: inherit; }
        .post-actions a:hover { color: #0F1419; text-decoration: underline; text-underline-offset: 3px; }
        .post-actions button:hover { color: #D6402C; text-decoration: underline; text-underline-offset: 3px; }
        .post-actions .like-btn { display: inline-flex; align-items: center; gap: 0.3rem; }
        .post-actions .like-btn .count { font-variant-numeric: tabular-nums; }
        .post-actions .like-btn.liked { color: #D6402C; }
        .post-actions a:focus-visible, .post-actions button:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; border-radius: 4px; }
        .empty { color: #5B6570; text-align: center; padding: 3.5rem 1rem; }
        .composer { padding: 0.9rem 1rem 1.1rem; border-bottom: 1px solid #EFF1F4; }
        .composer .form-group { margin-bottom: 0.8rem; }
        .composer label { display: block; color: #5B6570; margin-bottom: 0.3rem; font-size: 0.8rem; font-weight: 700; }
        .composer input[type="text"], .composer textarea, .composer select { width: 100%; padding: 0.6rem 0.8rem; border: 1px solid #D3D9DE; border-radius: 10px; font-size: 0.95rem; font-family: inherit; background: #fff; color: #0F1419; }
        .composer textarea { min-height: 96px; resize: vertical; line-height: 1.7; }
        .composer input:focus, .composer textarea:focus, .composer select:focus { outline: none; border-color: #0F1419; box-shadow: 0 0 0 3px rgba(232, 121, 43, 0.18); }
        .composer-foot { display: flex; justify-content: space-between; align-items: center; gap: 0.8rem; }
        .counter { color: #5B6570; font-size: 0.8rem; font-variant-numeric: tabular-nums; }
        .counter.over { color: #D6402C; font-weight: 700; }
        .post-btn { background: #0F1419; color: #fff; border: none; padding: 0.55rem 1.5rem; border-radius: 999px; font-size: 0.9rem; font-weight: 700; cursor: pointer; font-family: inherit; }
        .post-btn:hover { background: #272C30; }
        .post-btn:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; }
        .drafts-link { margin-left: auto; color: #5B6570; font-size: 0.85rem; font-weight: 600; }
        .composer-buttons { display: flex; gap: 0.5rem; }
        .draft-btn { background: #fff; color: #0F1419; border: 1px solid #D3D9DE; padding: 0.55rem 1.2rem; border-radius: 999px; font-size: 0.9rem; font-weight: 700; cursor: pointer; font-family: inherit; }
        .draft-btn:hover { background: #F7F8F9; }
        .draft-btn:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; }
        .error { color: #D6402C; font-size: 0.83rem; margin-top: 0.3rem; }
        .search { padding: 0.8rem 1rem; border-bottom: 1px solid #EFF1F4; }
        .search-row { display: flex; gap: 0.5rem; }
        .search input { flex: 1; min-width: 0; padding: 0.5rem 0.9rem; border: 1px solid #D3D9DE; border-radius: 999px; font-size: 0.95rem; font-family: inherit; background: #fff; color: #0F1419; }
        .search input:focus { outline: none; border-color: #0F1419; box-shadow: 0 0 0 3px rgba(232, 121, 43, 0.18); }
        .search-title { min-width: 0; overflow-wrap: anywhere; }
        .page-title a { flex-shrink: 0; }
    </style>
</head>
<body>
    <div class="col">
        <header class="chrome">
            <div class="chrome-row">
                <a href="{{ route('posts.index') }}" class="brand"><span class="mark">つ</span>つぶやき投稿アプリ</a>
                <div class="me">
                    <span class="name">{{ auth()->user()->name }}（{{ auth()->user()->email }}）</span>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="logout-btn">ログアウト</button>
                    </form>
                </div>
            </div>
            <div class="page-title">
                @if($tag)
                    <a href="{{ route('posts.index') }}">← ホーム</a>
                    <span>#{{ $tag->name }}</span>
                @elseif($isSearch)
                    <a href="{{ route('posts.index') }}">← ホーム</a>
                    <span class="search-title">「{{ $keyword }}」の検索結果</span>
                @else
                    ホーム
                    <a href="{{ route('drafts.index') }}" class="drafts-link">下書き</a>
                @endif
            </div>
        </header>

        <main class="feed">
            {{-- タグの絞り込み画面には検索欄を出さない --}}
            @unless($tag)
            {{-- 101 字のエラーを出せるよう maxlength は付けない。空欄でも送れるよう required も付けない --}}
            <form class="search" action="{{ route('posts.index') }}" method="GET" role="search">
                <div class="search-row">
                    <input type="search" name="q" value="{{ $keyword }}" placeholder="キーワードで検索" aria-label="キーワード">
                    <button type="submit" class="draft-btn">検索</button>
                </div>
                @if($searchError)
                    <p class="error">{{ $searchError }}</p>
                @endif
            </form>
            @endunless

            {{-- タグの絞り込み画面と検索結果には投稿フォームを出さない --}}
            @unless($tag || $isSearch)
            <form class="composer" action="{{ route('posts.store') }}" method="POST">
                @csrf

                <div class="form-group">
                    <label for="title">タイトル</label>
                    <input type="text" id="title" name="title" value="{{ old('title') }}" required>
                    @error('title')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="category_id">トピック</label>
                    <select id="category_id" name="category_id" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('category_id')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="content">本文</label>
                    <textarea id="content" name="content">{{ old('content') }}</textarea>
                    @error('content')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <fieldset class="form-group">
                    <legend>タグ</legend>
                    {{-- 絞り込み中のタグを表す $tag と重ならないよう、選択肢は $option で回す --}}
                    @foreach ($tags as $option)
                        <label class="tag-option"><input type="checkbox" name="tag_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, (array) old('tag_ids', [])))>#{{ $option->name }}</label>
                    @endforeach
                    @if($errors->has('tag_ids') || $errors->has('tag_ids.*'))
                        <p class="error">{{ $errors->first('tag_ids') ?: $errors->first('tag_ids.*') }}</p>
                    @endif
                </fieldset>

                <div class="composer-foot">
                    <span class="counter" id="content-counter" aria-live="polite">残り 140 字</span>
                    <div class="composer-buttons">
                        {{-- タイトル欄で Enter を押したときは先頭の送信ボタンが使われるので、「ポストする」を先に置く --}}
                        <button type="submit" class="post-btn">ポストする</button>
                        {{-- 下書きは空でも保存できるので、ブラウザの必須チェックを通さない --}}
                        <button type="submit" name="action" value="draft" formnovalidate class="draft-btn">下書き保存</button>
                    </div>
                </div>
            </form>
            @endunless

            @if($posts->isEmpty())
                <p class="empty">{{ $tag ? 'このタグのポストはありません。' : ($isSearch ? '一致するポストはありません。' : 'まだポストがありません。') }}</p>
            @else
                @php
                    // アイコンの色は登録した名前から決まる（crc32 % 18）
                    $grad = [
                        ['#5B8DEF', '#3F5FD0'],
                        ['#E8A23D', '#C97F1B'],
                        ['#34B58B', '#1E8A6E'],
                        ['#E05252', '#B93245'],
                        ['#8E6AE0', '#6748BE'],
                        ['#3FB0C9', '#2884A5'],
                        ['#F2865C', '#DB5A34'],
                        ['#6D7BE0', '#4A55C2'],
                        ['#8FAE3E', '#6C8A26'],
                        ['#31B183', '#188064'],
                        ['#7C93B5', '#56718F'],
                        ['#F7A934', '#E8721F'],
                        ['#EF6A6A', '#CE3A50'],
                        ['#9B6CE8', '#6E48C9'],
                        ['#E45FA3', '#C13A85'],
                        ['#B58A5C', '#8F653A'],
                        ['#55A8E2', '#3380BC'],
                        ['#4E9E8E', '#2F7A6B'],
                    ];
                    $topicTone = [
                        'お知らせ' => ['#FFF3DC', '#8A5714'],
                        '技術メモ' => ['#E8F1FD', '#2F5AA8'],
                        '雑記' => ['#F0F1F3', '#57606A'],
                    ];
                @endphp
                @foreach ($posts as $post)
                    @php
                        [$g1, $g2] = $grad[crc32($post->user->name) % count($grad)];
                        [$tBg, $tFg] = $topicTone[$post->category->name] ?? ['#F0F1F3', '#57606A'];
                    @endphp
                    <article class="post">
                        <div class="avatar" style="background: linear-gradient(135deg, {{ $g1 }}, {{ $g2 }});">{{ mb_substr($post->user->name, 0, 1) }}</div>
                        <div class="post-body">
                            <div class="post-head">
                                <span class="name">{{ $post->user->name }}</span>
                                <span class="time">{{ $post->created_at->format('n月j日 H:i') }}</span>
                                @if($post->isEdited())
                                    <span class="edited">編集済み</span>
                                @endif
                                <span class="topic" style="background: {{ $tBg }}; color: {{ $tFg }};">{{ $post->category->name }}</span>
                            </div>
                            <p class="post-title">{{ $post->title }}</p>
                            <p class="post-text">{{ $post->content }}</p>
                            @if($post->tags->isNotEmpty())
                                <div class="tags">
                                    @foreach ($post->tags as $postTag)
                                        <a href="{{ route('tags.show', $postTag) }}" class="tag">#{{ $postTag->name }}</a>
                                    @endforeach
                                </div>
                            @endif
                            <div class="post-actions">
                                @can('update', $post)
                                    <a href="{{ route('posts.edit', $post) }}">編集</a>
                                @endcan
                                @can('delete', $post)
                                    <form action="{{ route('posts.destroy', $post) }}" method="POST" style="display: inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit">削除</button>
                                    </form>
                                @endcan
                                <a href="{{ route('posts.show', $post) }}">返信</a>
                                {{-- 押していれば DELETE で外し、押していなければ POST で付ける --}}
                                <form action="{{ route($post->liked_by_me ? 'likes.destroy' : 'likes.store', $post) }}" method="POST" style="display: inline;">
                                    @csrf
                                    @if($post->liked_by_me)
                                        @method('DELETE')
                                    @endif
                                    <button type="submit" class="like-btn{{ $post->liked_by_me ? ' liked' : '' }}" aria-pressed="{{ $post->liked_by_me ? 'true' : 'false' }}" aria-label="{{ $post->liked_by_me ? 'いいねを外す' : 'いいねする' }}">
                                        <span aria-hidden="true">{{ $post->liked_by_me ? '♥' : '♡' }}</span>
                                        <span class="count">{{ $post->likes_count }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            @endif
        </main>
    </div>

    {{-- 文字数カウンターは投稿フォームの #content を使うので、フォームと一緒に外す --}}
    @unless($tag || $isSearch)
    <script>
        (function () {
            var LIMIT = 140;
            var textarea = document.getElementById('content');
            var counter = document.getElementById('content-counter');

            function update() {
                // 改行は 1 字、絵文字なども 1 字として数える（サーバーの mb_strlen と同じ）。
                // サーバーは前後の空白・改行を取り除いてから判定するので、ここでも trim する
                var length = Array.from(textarea.value.replace(/\r\n/g, '\n').trim()).length;
                var left = LIMIT - length;
                counter.textContent = '残り ' + left + ' 字';
                counter.classList.toggle('over', left < 0);
            }

            textarea.addEventListener('input', update);
            update();
        })();
    </script>
    @endunless
</body>
</html>
