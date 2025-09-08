<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class AppointmentStatusUpdated implements ShouldBroadcastNow
{
    public function __construct(
        public array $appointment,
        public int $doctorId
    ) {}

    public function broadcastOn(): array
    {
        // same channel doctor.X
        return [new Channel("doctor.{$this->doctorId}")];
    }

    public function broadcastAs(): string
    {
        return 'appointment.status.updated';
    }

    public function broadcastWith(): array
    {
        return $this->appointment;
    }
}

