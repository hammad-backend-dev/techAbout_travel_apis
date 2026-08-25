<?php

namespace App\Console\Commands;

use App\Models\Booking;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Expire expired booking holds and release their seats';

    public function handle(): int
    {
        Booking::query()
            ->where('status', 'HELD')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($bookings) {
                foreach ($bookings as $booking) {
                    DB::transaction(function () use ($booking) {
                        $lockedBooking = Booking::query()
                            ->whereKey($booking->id)
                            ->lockForUpdate()
                            ->first();

                        if (!$lockedBooking) {
                            return;
                        }

                        // Another worker may already have processed it.
                        if (
                            $lockedBooking->status !== 'HELD' ||
                            !$lockedBooking->expires_at ||
                            $lockedBooking->expires_at->isFuture()
                        ) {
                            return;
                        }

                        $fare = $lockedBooking->fare()
                            ->lockForUpdate()
                            ->first();

                        if (!$fare) {
                            return;
                        }

                        $fare->increment('seats_left');

                        $lockedBooking->update([
                            'status' => 'EXPIRED',
                        ]);
                    });
                }
            });

        $this->info('Expired bookings processed.');

        return self::SUCCESS;
    }
}