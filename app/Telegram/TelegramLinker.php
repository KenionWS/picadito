<?php

namespace App\Telegram;

use App\Games\Streaks;
use App\Models\Message;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Une un Telegram con la cuenta de WhatsApp que pidió el link personal. */
class TelegramLinker
{
    public function __construct(private Streaks $streaks) {}

    /** La cuenta unida, o null si el link no existe o ya se usó. */
    public function link(string $token, string $telegramId): ?User
    {
        return DB::transaction(function () use ($token, $telegramId) {
            $user = $token === '' ? null : User::where('telegram_link_token', $token)->where('is_test', false)->lockForUpdate()->first();
            $other = User::where('telegram_id', $telegramId)->lockForUpdate()->first();
            if (! $user || $other?->status === 'blocked') {
                return null;
            }

            if ($other && $other->id !== $user->id) {
                // Si ese Telegram ya era de otro WhatsApp, solo se lo desvincula; si era una cuenta suelta, se junta.
                $other->wa_id ? $other->update(['telegram_id' => null]) : $this->absorb($other, $user);
            }

            $user->telegram_id = $telegramId;
            $user->telegram_blocked = false;
            $user->telegram_link_token = null;
            if ($user->status === 'unsubscribed') {
                $user->status = $user->alias ? 'active' : 'onboarding';
            }
            $user->save();
            UserSession::find($user->id)?->set('idle'); // la partida a medias se retoma con JUGAR

            return $user;
        });
    }

    /**
     * Pasa todo lo de $other a $user y borra $other. Si los dos jugaron el mismo día queda la partida de $user:
     * una sola por persona.
     */
    private function absorb(User $other, User $user): void
    {
        $played = Play::where('user_id', $user->id)->pluck('daily_challenge_id');
        $repeated = Play::where('user_id', $other->id)->whereIn('daily_challenge_id', $played)->pluck('id');
        PlayMove::whereIn('play_id', $repeated)->delete();
        Message::whereIn('play_id', $repeated)->update(['play_id' => null]);
        Play::whereIn('id', $repeated)->delete();

        Play::where('user_id', $other->id)->update(['user_id' => $user->id]);
        Message::where('user_id', $other->id)->update(['user_id' => $user->id]);
        User::where('id', $user->id)->where('referred_by_user_id', $other->id)->update(['referred_by_user_id' => null]);
        User::where('referred_by_user_id', $other->id)->update(['referred_by_user_id' => $user->id]);
        DB::table('leagues')->where('owner_user_id', $other->id)->update(['owner_user_id' => $user->id]);
        DB::table('league_members')->where('user_id', $other->id)
            ->whereNotIn('league_id', DB::table('league_members')->where('user_id', $user->id)->pluck('league_id'))
            ->update(['user_id' => $user->id]);
        DB::table('league_bans')->where('user_id', $other->id)
            ->whereNotIn('league_id', DB::table('league_bans')->where('user_id', $user->id)->pluck('league_id'))
            ->update(['user_id' => $user->id]);
        DB::table('photo_plays')->where('user_id', $other->id)
            ->whereNotIn('photo_game_id', DB::table('photo_plays')->where('user_id', $user->id)->pluck('photo_game_id'))
            ->update(['user_id' => $user->id]);
        DB::table('mines_plays')->where('user_id', $other->id)
            ->whereNotIn('mines_game_id', DB::table('mines_plays')->where('user_id', $user->id)->pluck('mines_game_id'))
            ->update(['user_id' => $user->id]);
        DB::table('lights_plays')->where('user_id', $other->id)
            ->whereNotIn('lights_game_id', DB::table('lights_plays')->where('user_id', $user->id)->pluck('lights_game_id'))
            ->update(['user_id' => $user->id]);
        DB::table('tubes_plays')->where('user_id', $other->id)
            ->whereNotIn('tubes_game_id', DB::table('tubes_plays')->where('user_id', $user->id)->pluck('tubes_game_id'))
            ->update(['user_id' => $user->id]);
        DB::table('path_plays')->where('user_id', $other->id)
            ->whereNotIn('path_game_id', DB::table('path_plays')->where('user_id', $user->id)->pluck('path_game_id'))
            ->update(['user_id' => $user->id]);
        DB::table('puzzle_plays')->where('user_id', $other->id)
            ->whereNotIn('puzzle_game_id', DB::table('puzzle_plays')->where('user_id', $user->id)->pluck('puzzle_game_id'))
            ->update(['user_id' => $user->id]);
        foreach (DB::table('rival_matches')->where('challenger_id', $other->id)->orWhere('rival_id', $other->id)->get() as $match) {
            $pair = array_map(fn ($id) => (int) $id === $other->id ? $user->id : (int) $id, ['challenger_id' => $match->challenger_id, 'rival_id' => $match->rival_id]);
            $mine = DB::table('rival_matches')->where('id', '!=', $match->id)->where('daily_challenge_id', $match->daily_challenge_id)->where($pair)->exists();
            $row = DB::table('rival_matches')->where('id', $match->id);
            $mine || $pair['challenger_id'] === $pair['rival_id'] ? $row->delete() : $row->update($pair);
        }
        DB::table('duels')->where('p0_user_id', $other->id)->update(['p0_user_id' => $user->id]);
        DB::table('duels')->where('p1_user_id', $other->id)->update(['p1_user_id' => $user->id]);
        DB::table('telegram_scores as s')->where('s.user_id', $other->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(DB::raw('(SELECT game, game_day FROM telegram_scores WHERE user_id = '.(int) $user->id.') AS mine'))
                ->whereColumn('mine.game', 's.game')->whereColumn('mine.game_day', 's.game_day'))
            ->update(['s.user_id' => $user->id]);
        foreach (['telegram_notices', 'telegram_scores', 'photo_plays', 'mines_plays', 'lights_plays', 'tubes_plays', 'path_plays', 'puzzle_plays', 'league_members', 'league_bans', 'results_deliveries', 'daily_notices', 'weekly_notices', 'user_sessions'] as $table) {
            DB::table($table)->where('user_id', $other->id)->delete();
        }

        // Si en WhatsApp no había llegado a elegir nombre, queda el de Telegram.
        $identity = $user->alias || ! $other->alias ? [] : $other->only(['alias', 'status', 'accepted_terms_at']);
        $other->delete();
        $user->refresh()->fill($identity);
        $this->streaks->recompute($user);

        Log::info('Cuenta de Telegram unida', ['from' => $other->id, 'to' => $user->id, 'plays_dropped' => $repeated->count()]);
    }
}
