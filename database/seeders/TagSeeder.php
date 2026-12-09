<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;

class TagSeeder extends Seeder
{
    public function run(): void
    {
        // 表示順は id の昇順なので、この順に登録する。何度実行しても増えない
        foreach (['Laravel', 'テスト', '日常', '失敗談', '勉強会'] as $name) {
            Tag::firstOrCreate(['name' => $name]);
        }
    }
}
