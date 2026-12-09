<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // 指定なしで作ったポストは公開にする（追加前のデータと既存テストのため）
            $table->string('status', 20)->default('published')->after('content');
        });

        // 下書きはタイトルか本文が空でも保存できる。Laravel 10 の change() には doctrine/dbal が要るので SQL で直す
        DB::statement('ALTER TABLE posts MODIFY title VARCHAR(255) NULL');
        DB::statement('ALTER TABLE posts MODIFY content TEXT NULL');
    }

    public function down(): void
    {
        // status を落とすと下書きと公開の区別が消え、残した下書きがそのまま公開ポストとしてタイムラインに出てしまう。
        // 公開してしまうより消すほうが安全なので、列を落とす前に下書きを消す（付いていたタグはカスケードで消える）
        DB::table('posts')->where('status', 'draft')->delete();

        // NOT NULL に戻せるよう、空の値を空文字にしてから戻す
        DB::statement("UPDATE posts SET title = '' WHERE title IS NULL");
        DB::statement("UPDATE posts SET content = '' WHERE content IS NULL");
        DB::statement('ALTER TABLE posts MODIFY title VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE posts MODIFY content TEXT NOT NULL');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
