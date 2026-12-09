<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>下書き / つぶやき投稿アプリ</title>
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
        .page-title { padding: 0.55rem 1rem 0.7rem; font-weight: 800; font-size: 1.06rem; display: flex; gap: 0.8rem; }
        .page-title a:hover { text-decoration: underline; text-underline-offset: 3px; }
        .post { padding: 0.9rem 1rem; border-bottom: 1px solid #EFF1F4; }
        .post:hover { background: #F7F8F9; }
        .post-head { display: flex; align-items: baseline; gap: 0.3rem; flex-wrap: wrap; }
        .post-head .time { color: #5B6570; font-size: 0.82rem; font-variant-numeric: tabular-nums; }
        .topic { margin-left: auto; border-radius: 999px; padding: 0.1rem 0.6rem; font-size: 0.7rem; font-weight: 700; }
        .post-title { font-weight: 700; font-size: 0.96rem; margin: 0.28rem 0 0.06rem; }
        .post-title.untitled { color: #5B6570; font-weight: 600; }
        .post-text { font-size: 0.94rem; line-height: 1.7; color: #0F1419; overflow-wrap: anywhere; white-space: pre-wrap; }
        .post-actions { display: flex; gap: 1.2rem; margin-top: 0.5rem; }
        .post-actions a, .post-actions button { background: none; border: none; padding: 0; color: #5B6570; font-size: 0.8rem; font-weight: 600; cursor: pointer; font-family: inherit; }
        .post-actions a:hover { color: #0F1419; text-decoration: underline; text-underline-offset: 3px; }
        .post-actions button:hover { color: #D6402C; text-decoration: underline; text-underline-offset: 3px; }
        .post-actions a:focus-visible, .post-actions button:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; border-radius: 4px; }
        .empty { color: #5B6570; text-align: center; padding: 3.5rem 1rem; }
    </style>
</head>
<body>
    @php
        $topicTone = [
            'お知らせ' => ['#FFF3DC', '#8A5714'],
            '技術メモ' => ['#E8F1FD', '#2F5AA8'],
            '雑記' => ['#F0F1F3', '#57606A'],
        ];
    @endphp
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
                <a href="{{ route('posts.index') }}">← ホーム</a>
                <span>下書き</span>
            </div>
        </header>
        <main>
            @forelse ($drafts as $draft)
                @php
                    [$tBg, $tFg] = $topicTone[$draft->category->name] ?? ['#F0F1F3', '#57606A'];
                @endphp
                <article class="post">
                    <div class="post-head">
                        <span class="time">{{ $draft->updated_at->format('n月j日 H:i') }} 保存</span>
                        <span class="topic" style="background: {{ $tBg }}; color: {{ $tFg }};">{{ $draft->category->name }}</span>
                    </div>
                    @if(filled($draft->title))
                        <p class="post-title">{{ $draft->title }}</p>
                    @else
                        <p class="post-title untitled">（タイトルなし）</p>
                    @endif
                    @if(filled($draft->content))
                        <p class="post-text">{{ $draft->content }}</p>
                    @endif
                    <div class="post-actions">
                        <a href="{{ route('posts.edit', $draft) }}">編集</a>
                        <form action="{{ route('posts.destroy', $draft) }}" method="POST" style="display: inline;">
                            @csrf
                            @method('DELETE')
                            <button type="submit">削除</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="empty">下書きはありません。</p>
            @endforelse
        </main>
    </div>
</body>
</html>
