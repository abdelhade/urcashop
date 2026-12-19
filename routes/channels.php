<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| All channels are namespaced by tenant id because a single Reverb server
| is shared by every store. Authorization always re-checks that the
| channel's tenant matches the tenant resolved from the request domain.
|
*/

Broadcast::channel('tenant.{tenantId}.user.{id}', function ($user, $tenantId, $id) {
    return tenant('id') === $tenantId && (string) $user->id === (string) $id;
});

Broadcast::channel('tenant.{tenantId}.orders', function ($user, $tenantId) {
    return tenant('id') === $tenantId && $user->isStaff();
});

Broadcast::channel('tenant.{tenantId}.dashboard', function ($user, $tenantId) {
    return tenant('id') === $tenantId && in_array($user->role, ['owner', 'admin'], true);
});
