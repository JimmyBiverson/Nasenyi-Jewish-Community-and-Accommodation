<?php

namespace App\Services;

use App\Jobs\SendContactReply;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class ContactReplies
{
    public static function submit(Request $request, array $target): void
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:5000'], 'reply_key' => ['required', 'uuid']]);
        DB::table('contact_replies')->insertOrIgnore($target + [
            'author_id' => $request->user()->id, 'request_key' => $data['reply_key'],
            'body' => Crypt::encryptString($data['reply']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reply = DB::table('contact_replies')->where($target)->where('request_key', $data['reply_key'])
            ->where('delivery', 'pending')->value('id');
        if ($reply !== null) {
            try {
                SendContactReply::dispatch($reply)->afterCommit();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    public static function history(array $target): Collection
    {
        return DB::table('contact_replies')->where($target)->latest('id')->limit(25)->get()->each(
            fn ($reply) => $reply->body = Crypt::decryptString($reply->body),
        );
    }

    public static function retryPending(): void
    {
        DB::table('contact_replies')->where('delivery', 'pending')->where('created_at', '<', now()->subMinutes(2))
            ->orderBy('id')->limit(50)->pluck('id')->each(fn (int $id) => SendContactReply::dispatch($id));
    }
}
