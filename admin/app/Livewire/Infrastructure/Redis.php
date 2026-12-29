<?php

namespace App\Livewire\Infrastructure;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Services\RedisMonitor;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Redis — Infraestrutura')]
class Redis extends Component
{
    use AuthorizesAdminActions;

    public function mount(): void
    {
        $this->authorizePermission();
    }

    public function refreshStatus(RedisMonitor $monitor): void
    {
        $this->authorizePermission();
    }

    public function render(RedisMonitor $monitor): View
    {
        $this->authorizePermission();

        return view('livewire.infrastructure.redis', ['metrics' => $monitor->snapshot()]);
    }

    private function authorizePermission(): void
    {
        abort_unless(auth()->user()?->can('redis.view'), 403);
    }
}
