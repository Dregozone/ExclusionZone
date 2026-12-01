<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The curve this migration converts to, fixed here so later config changes don't rewrite history.
     */
    private const NEW_BASE = 25;

    private const NEW_EXPONENT = 1.65;

    /**
     * Move every skill from the old linear curve (level × 100) to the new one. Each survivor keeps their level,
     * and their XP within it is scaled so they're just as far through the level as before. Also adds what the
     * tier milestones need: a title survivors can display, a toast waiting for them, and radio announcements.
     */
    public function up(): void
    {
        $this->convertExperience(
            fn (int $level): int => $level * 100,
            fn (int $level): int => $this->newCurve($level),
        );

        Schema::table('users', function (Blueprint $table) {
            $table->string('display_title', 80)->nullable()->after('name');
            $table->string('milestone_report', 500)->nullable();
        });

        Schema::table('radio_messages', function (Blueprint $table) {
            $table->boolean('is_announcement')->default(false)->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->dropColumn('is_announcement');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['display_title', 'milestone_report']);
        });

        $this->convertExperience(
            fn (int $level): int => $this->newCurve($level),
            fn (int $level): int => $level * 100,
        );
    }

    private function newCurve(int $level): int
    {
        return max(1, (int) floor(self::NEW_BASE * (max(1, $level) ** self::NEW_EXPONENT)));
    }

    /**
     * @param  callable(int): int  $fromCurve
     * @param  callable(int): int  $toCurve
     */
    private function convertExperience(callable $fromCurve, callable $toCurve): void
    {
        DB::table('user_skills')->orderBy('id')->chunkById(500, function ($skills) use ($fromCurve, $toCurve): void {
            foreach ($skills as $skill) {
                $level = max(1, (int) $skill->level);
                $fromNeeded = max(1, $fromCurve($level));
                $toNeeded = max(1, $toCurve($level));
                $progress = min(1, max(0, (int) $skill->xp / $fromNeeded));
                $xp = min($toNeeded - 1, (int) floor($progress * $toNeeded));

                if ($xp !== (int) $skill->xp) {
                    DB::table('user_skills')->where('id', $skill->id)->update(['xp' => max(0, $xp)]);
                }
            }
        });
    }
};
