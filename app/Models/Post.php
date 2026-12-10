<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Normalizer;

class Post extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'user_id',
        'category_id',
        'title',
        'content',
        'status',
    ];

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('posts.status', self::STATUS_PUBLISHED);
    }

    public function scopeDrafts(Builder $query): void
    {
        $query->where('posts.status', self::STATUS_DRAFT);
    }

    /**
     * 作成後に一度でも更新されたか。列は増やさず、updated_at が created_at より後かで見る。
     * リプライは posts.updated_at を触らないので、リプライが付いただけでは編集済みにならない。
     */
    public function isEdited(): bool
    {
        return $this->updated_at->gt($this->created_at);
    }

    /**
     * すべての言葉が、タイトルか本文のどちらかに含まれるか。
     * DB の照合順序では「ひらがなとカタカナは区別し、全角と半角は区別しない」を表せないので、PHP で比べる。
     *
     * @param  array<int, string>  $words
     */
    public function matchesKeywords(array $words): bool
    {
        $title = self::normalizeForSearch((string) $this->title);
        $content = self::normalizeForSearch((string) $this->content);

        foreach ($words as $word) {
            $word = self::normalizeForSearch($word);

            if (! str_contains($title, $word) && ! str_contains($content, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 大文字小文字と全角半角の違いをなくす。かなの種類と濁点の有無は残る。
     */
    private static function normalizeForSearch(string $text): string
    {
        // a: 全角英数記号を半角に、s: 全角空白を半角に、K と V: 半角カナを濁点ごと全角にする
        $text = mb_convert_kana($text, 'asKV');

        // 次の全角記号は a の対象外なので、個別に半角にする
        $text = strtr($text, [
            '＂' => '"', '＇' => "'", '＼' => '\\', '～' => '~',
            '￠' => '¢', '￡' => '£', '￢' => '¬', '￣' => '¯', '￤' => '¦', '￥' => '¥',
            '｟' => '⦅', '｠' => '⦆',
        ]);

        // 結合文字の濁点・半濁点を 1 文字に合成する。半角カナに付いたものも合成できるよう、全角にしたあとで行う
        $composed = Normalizer::normalize($text, Normalizer::FORM_C);

        // 不正な文字コードでは false が返るので、そのときは合成せずに比べる
        if ($composed !== false) {
            $text = $composed;
        }

        return mb_strtolower($text);
    }

    /**
     * タイムラインとタグの絞り込み画面で共通の取得条件。
     */
    public function scopeTimeline(Builder $query): void
    {
        // 同時刻のポストが入れ替わらないよう id の降順も使う
        // いいねの数と、ログイン中の本人が押しているかは 1 回のクエリにまとめて取る（N+1 を避ける）
        // 下書きは本人にも出さない。タグの絞り込み画面も同じスコープなので、ここ 1 か所で両方から外れる
        $query->published()
            ->with(['user', 'category', 'tags'])
            ->withCount('likes')
            ->withExists(['likes as liked_by_me' => fn ($query) => $query->where('user_id', auth()->id())])
            ->latest()->latest('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Reply::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('tags.id');
    }
}
