<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Notifications (the bell). A user may only listen to their own channel.
Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->id === $id);
