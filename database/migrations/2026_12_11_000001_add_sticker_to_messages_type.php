<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Stickers de reacción: messages.type suma 'sticker'.
return new class extends Migration
{
    private const TYPES = ['text', 'interactive', 'button_reply', 'list_reply', 'image', 'template', 'unsupported'];

    public function up(): void
    {
        $this->setTypes([...self::TYPES, 'sticker']);
    }

    public function down(): void
    {
        // Los stickers ya logueados pasan a 'image' para no romper el ENUM anterior.
        DB::table('messages')->where('type', 'sticker')->update(['type' => 'image']);
        $this->setTypes(self::TYPES);
    }

    private function setTypes(array $types): void
    {
        $list = implode(', ', array_map(fn ($t) => "'$t'", $types));
        DB::statement("ALTER TABLE messages MODIFY type ENUM($list) NOT NULL");
    }
};
