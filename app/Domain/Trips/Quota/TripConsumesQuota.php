<?php

namespace App\Domain\Trips\Quota;

use App\Models\Trip;

/**
 * Which trips hold their PO quota — the one place to change it.
 *
 * Decision ج1 as revised (2026-12-09, replacing "every trip that is not
 * cancelled"): a trip is deducted when the CLIENT APPROVES it, or — when it
 * gets there without the client's approval (created completed, GCM's final
 * approval without the client, rejecting the client's objection) — when it
 * is COMPLETED. So a trip awaiting the client or rejected by them holds
 * nothing; an approved or completed one holds one consumption; cancelling
 * gives it back ("as if it never was", FRD).
 */
final class TripConsumesQuota
{
    public const STATUSES = [Trip::STATUS_CLIENT_APPROVED, Trip::STATUS_COMPLETED];

    public static function status(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    public static function trip(Trip $trip): bool
    {
        return self::status($trip->status);
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return self::STATUSES;
    }
}
