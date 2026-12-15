<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventNotification;

class EventWorkspaceData
{
    public static function forEvent(Event $event, int $userId): array
    {
        $terms = $event->terms()->orderBy('date')->orderBy('starts_at')->get();

        $activities = $event->proposals()
            ->where('type', 'activity')
            ->orderBy('id')
            ->get(['id', 'name']);

        $places = $event->proposals()
            ->where('type', 'place')
            ->orderBy('id')
            ->get(['id', 'name', 'description']);

        $memberships = $event->memberships()
            ->with(['availabilities', 'votes'])
            ->get();

        $myVotes = $memberships
            ->firstWhere('user_id', $userId)
            ?->votes
            ->pluck('proposal_id')
            ->all() ?? [];

        $termResults = $terms->map(function ($term) use ($memberships, $activities): array {
            $responseCount = function (string $response) use ($memberships, $term): int {
                return $memberships->filter(
                    fn ($membership) => $membership->availabilities
                        ->firstWhere('term_id', $term->id)
                        ?->response === $response
                )->count();
            };

            $availableMembers = $memberships->filter(
                fn ($membership) => $membership->availabilities
                    ->firstWhere('term_id', $term->id)
                    ?->response === 'available'
            );

            $available = $availableMembers->count();
            $maybe = $responseCount('maybe');
            $unavailable = $responseCount('unavailable');

            return [
                'term_id' => $term->id,
                'available' => $available,
                'maybe' => $maybe,
                'unavailable' => $unavailable,
                'unanswered' => max(0, $memberships->count() - $available - $maybe - $unavailable),
                'activities' => $activities->map(fn ($activity) => [
                    'proposal_id' => $activity->id,
                    'name' => $activity->name,
                    'votes' => $availableMembers->filter(
                        fn ($membership) => $membership->votes->contains('proposal_id', $activity->id)
                    )->count(),
                ])->values()->all(),
            ];
        })->values()->all();

        $notifications = EventNotification::query()
            ->where('recipient_id', $userId)
            ->whereHas('planVersion', fn ($query) => $query->where('event_id', $event->id))
            ->with('planVersion')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'title' => $notification->event_type === 'plan_created'
                    ? 'Zatwierdzono plan wydarzenia'
                    : 'Zaktualizowano plan wydarzenia',
                'description' => $notification->planVersion
                    ? 'Wersja planu: '.$notification->planVersion->version_number
                    : null,
                'created_at' => $notification->created_at->toIso8601String(),
                'is_read' => (bool) $notification->is_read,
            ])->values()->all();

        return [
            'activity_options' => $activities->map(fn ($activity) => [
                'id' => $activity->id,
                'name' => $activity->name,
                'my_vote' => in_array($activity->id, $myVotes, true),
            ])->values()->all(),
            'place_options' => $places->map(fn ($place) => [
                'id' => $place->id,
                'name' => $place->name,
                'description' => $place->description,
            ])->values()->all(),
            'term_results' => $termResults,
            'notifications' => $notifications,
        ];
    }
}
