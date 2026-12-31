<?php

namespace App\Support\Messaging;

use App\Models\AuditLog;
use App\Models\CommunicationConsent;
use App\Models\PersonContact;
use App\Models\Suppression;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Takes effect at once, also for campaigns that are being sent. */
final class OptOut
{
    /** No messages of any kind to this number or address any more. */
    public static function everything(string $channel, string $address, string $source): void
    {
        DB::transaction(function () use ($channel, $address, $source) {
            $entry = Suppression::firstOrCreate(['channel' => $channel, 'value_normalized' => $address], ['reason' => $source, 'recorded_by' => Auth::id()]);
            self::withdraw($channel, $address, CommunicationConsent::PURPOSES, $source);
            if ($entry->wasRecentlyCreated) {
                AuditLog::record('optout.added', $entry, null, ['channel' => $channel, 'source' => $source]);
            }
        });
    }

    /** Recorded for everyone who has this number, because we cannot know which of them asked. */
    public static function withdraw(string $channel, string $address, array $purposes, string $source): void
    {
        $people = PersonContact::whereIn('type', Channels::TYPES[$channel])->where('value_normalized', $address)->distinct()->pluck('person_id');
        foreach ($people as $personId) {
            $rows = CommunicationConsent::where(['person_id' => $personId, 'channel' => $channel])->where('status', '!=', 'unknown')->orderByDesc('id')->get();
            foreach ($purposes as $purpose) {
                if (Reach::latest($rows, $purpose, $address)?->status !== 'withdrawn') {
                    CommunicationConsent::create([
                        'person_id' => $personId, 'channel' => $channel, 'purpose' => $purpose, 'value_normalized' => $address,
                        'status' => 'withdrawn', 'source' => $source, 'withdrawn_at' => now(), 'recorded_by' => Auth::id(),
                    ]);
                }
            }
        }
    }
}
