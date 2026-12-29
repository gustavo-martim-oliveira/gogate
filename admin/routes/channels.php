<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('gogate.incidents', function (User $user): bool {
    return $user->is_admin || $user->hasAnyRole(['Super Admin', 'Administrator', 'Operator']);
});
