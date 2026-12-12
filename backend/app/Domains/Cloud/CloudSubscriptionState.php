<?php

namespace App\Domains\Cloud;

use App\Models\CloudLicenseException;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudSubscriptionGrace;
use App\Models\CloudSubscriptionTransition;

final class CloudSubscriptionState
{
    public static function snapshot(CloudSubscription $root, ?CloudSubscriptionEvent $latest = null): array
    {
        $latest ??= CloudSubscriptionEvent::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->latest('revision')->firstOrFail();
        $transition = CloudSubscriptionTransition::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->latest('revision')->first();

        $grace = CloudSubscriptionGrace::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->latest('revision')->first();

        $exceptionRevision = (int) (CloudLicenseException::where('tenant_id', $root->tenant_id)->where('cloud_subscription_id', $root->id)->max('revision') ?? 0);

        return ['grace' => $grace ? self::grace($grace, $latest->id) : null, 'revision' => max($latest->revision, $transition?->revision ?? 0, $grace?->revision ?? 0, $exceptionRevision), 'continuation' => $transition?->to_state ?? 'enabled', 'last_transition' => $transition ? self::transition($transition) : null];
    }

    public static function transition(CloudSubscriptionTransition $event): array
    {
        return ['id' => $event->id, 'revision' => $event->revision, 'from_state' => $event->from_state, 'to_state' => $event->to_state, 'timezone' => $event->timezone, 'reason' => $event->reason, 'actor_id' => $event->created_by, 'created_at' => $event->created_at->toISOString()];
    }

    public static function grace(CloudSubscriptionGrace $grace, int $latestPeriod): array
    {
        $status = $grace->source_event_id !== $latestPeriod ? 'superseded' : (now()->gte($grace->ends_at) ? 'expired' : (now()->lt($grace->starts_at) ? 'scheduled' : 'active'));

        return ['id' => $grace->id, 'revision' => $grace->revision, 'source_event_id' => $grace->source_event_id, 'granted_days' => $grace->granted_days, 'timezone' => $grace->timezone, 'starts_at' => $grace->starts_at->toISOString(), 'ends_at' => $grace->ends_at->toISOString(), 'reason' => $grace->reason, 'actor_id' => $grace->created_by, 'created_at' => $grace->created_at->toISOString(), 'status' => $status];
    }
}
