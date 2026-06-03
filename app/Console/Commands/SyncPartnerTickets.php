<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Models\Ticket;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('tickets:sync')]
#[Description('Sync partner travel tickets and refresh Redis Cache')]
class SyncPartnerTickets extends Command
{
    /**
     * Execute the Artisan console command.
     */
    public function handle()
    {
        $this->info('Starting partner ticket synchronization...');
        Log::info('Artisan Command: Initiated partner ticket synchronization...');

        // Simulated ticket data feed from partner API
        // In production: $response = Http::get('https://api.partner.com/tickets');
        $partnerTickets = [
            [
                'title' => 'Phu Quoc Tour 3D2N',
                'description' => 'Explore Phu Quoc island with all-inclusive 4-star hotel stay.',
                'original_price' => 1100000.00,
                'stock' => 50,
            ],
            [
                'title' => 'Ba Na Hills Da Nang Cable Car Ticket',
                'description' => 'Round-trip cable car ticket to Ba Na Hills including buffet lunch.',
                'original_price' => 850000.00,
                'stock' => 120,
            ],
            [
                'title' => 'Ha Long Bay 1-Day Tour',
                'description' => '5-star cruise through Ha Long Bay visiting Sung Sot cave and Ti Top island.',
                'original_price' => 650000.00,
                'stock' => 30,
            ]
        ];

        $syncCount = 0;

        // Iterate and persist ticket details in DB
        foreach ($partnerTickets as $item) {
            $originalPrice = $item['original_price'];

            $ticket = Ticket::updateOrCreate(
                ['title' => $item['title']],
                [
                    'description' => $item['description'],
                    'original_price' => $originalPrice,
                    'agent_price' => $originalPrice * 1.15,
                    'collaborator_price' => $originalPrice * 1.25,
                    'stock' => $item['stock']
                ]
            );

            // Cache ticket details in Redis for 24 hours
            $cacheKey = "ticket_detail:{$ticket->id}";
            Cache::put($cacheKey, $ticket, now()->addHours(24));

            $this->line(" - Synced successfully: {$ticket->title} (ID: {$ticket->id})");
            $syncCount++;
        }

        Log::info("Artisan Command: Successfully synchronized {$syncCount} tickets.");
        $this->info("Sync complete. Updated {$syncCount} tickets and refreshed Redis Cache.");
    }
}
