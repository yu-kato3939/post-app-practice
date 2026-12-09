<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
