<?php

namespace App\Domains\Cloud;

use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudSubscriptionTransition;

final class CloudSubscriptionState
{
    public static function snapshot(CloudSubscription $root, ?CloudSubscriptionEvent $latest = null): array
    {
        $latest ??= CloudSubscriptionEvent::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->latest('revision')->firstOrFail();
        $transition = CloudSubscriptionTransition::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->latest('revision')->first();

        return ['revision' => max($latest->revision, $transition?->revision ?? 0), 'continuation' => $transition?->to_state ?? 'enabled', 'last_transition' => $transition ? self::transition($transition) : null];
    }

    public static function transition(CloudSubscriptionTransition $event): array
    {
        return ['id' => $event->id, 'revision' => $event->revision, 'from_state' => $event->from_state, 'to_state' => $event->to_state, 'timezone' => $event->timezone, 'reason' => $event->reason, 'actor_id' => $event->created_by, 'created_at' => $event->created_at->toISOString()];
    }
}
