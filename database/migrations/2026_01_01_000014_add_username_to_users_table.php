<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('name');
        });

        $existing = DB::table('users')
            ->whereNotNull('username')
            ->pluck('username')
            ->all();
        $used = array_fill_keys(array_map('strtolower', $existing), true);

        $users = DB::table('users')
            ->whereNull('username')
            ->orderBy('id')
            ->get(['id', 'email']);

        foreach ($users as $user) {
            $localPart = strstr((string) $user->email, '@', true);
            $raw = $localPart !== false && $localPart !== '' ? $localPart : 'user'.$user->id;
            $base = strtolower((string) preg_replace('/[^a-z0-9._-]/i', '_', $raw));
            $base = trim($base, '._-');

            if ($base === '') {
                $base = 'user'.$user->id;
            }

            $base = substr($base, 0, 50);
            $candidate = $base;
            $suffix = 1;

            while (isset($used[$candidate])) {
                $suffixText = (string) $suffix;
                $candidate = substr($base, 0, 50 - strlen($suffixText)).$suffixText;
                $suffix++;
            }

            $used[$candidate] = true;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $candidate]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
