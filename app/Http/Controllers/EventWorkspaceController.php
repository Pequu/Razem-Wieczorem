<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventWorkspaceController extends Controller
{
    public function joinByCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6}$/']]);

        $event = Event::query()
            ->where('short_invitation', trim($data['code']))
            ->first();

        if (! $event) {
            throw ValidationException::withMessages(['code' => 'Nie znaleziono wydarzenia o podanym kodzie.']);
        }

        return to_route('events.invite', ['code' => $event->invitation_code]);
    }

    public function updateAnswers(Request $request, Event $event): RedirectResponse
    {
        $userId = (int) $request->user()->id;

        $isOrganizer = (int) $event->organizer_id === $userId;
        $isMember = $event->memberships()->where('user_id', $userId)->exists();

        abort_unless($isOrganizer || $isMember, 403);
        abort_unless($event->voting_status === 'open', 403);

        $data = $request->validate([
            'availabilities' => ['present', 'array'],

            'availabilities.*.term_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('terms', 'id')->where('event_id', $event->id),
            ],

            'availabilities.*.response' => [
                'required',
                Rule::in(['available', 'unavailable', 'maybe']),
            ],

            'activity_ids' => ['present', 'array'],

            'activity_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('proposals', 'id')
                    ->where('event_id', $event->id)
                    ->where('type', 'activity'),
            ],
        ]);

        DB::transaction(function () use ($event, $userId, $isOrganizer, $data): void {
            $membership = $event->memberships()->firstOrCreate(
                ['user_id' => $userId],
                ['role' => $isOrganizer ? 'organizer' : 'member']
            );

            foreach ($data['availabilities'] as $answer) {
                $membership->availabilities()->updateOrCreate(
                    ['term_id' => $answer['term_id']],
                    ['response' => $answer['response']]
                );
            }

            $membership->votes()
                ->whereHas('proposal', fn ($query) => $query
                    ->where('event_id', $event->id)
                    ->where('type', 'activity'))
                ->delete();

            foreach ($data['activity_ids'] as $proposalId) {
                $membership->votes()->create(['proposal_id' => $proposalId]);
            }
        });

        return to_route('events.show', [
            'event' => $event->id,
            'view' => 'answers',
        ]);
    }

    public function confirmPlan(Request $request, Event $event): RedirectResponse
    {
        abort_unless((int) $event->organizer_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'term_id' => [
                'required',
                'integer',
                Rule::exists('terms', 'id')->where('event_id', $event->id),
            ],

            'activity_proposal_id' => [
                'nullable',
                'integer',
                Rule::exists('proposals', 'id')
                    ->where('event_id', $event->id)
                    ->where('type', 'activity'),
            ],

            'place_proposal_id' => [
                'nullable',
                'integer',
                Rule::exists('proposals', 'id')
                    ->where('event_id', $event->id)
                    ->where('type', 'place'),
            ],
        ]);

        DB::transaction(function () use ($event, $data): void {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            $nextVersion = (int) $event->planVersions()->max('version_number') + 1;

            $plan = $event->planVersions()->create([
                'version_number' => $nextVersion,
                'term_id' => $data['term_id'],
                'activity_proposal_id' => $data['activity_proposal_id'] ?? null,
                'place_proposal_id' => $data['place_proposal_id'] ?? null,
                'saved_at' => now(),
            ]);

            $recipientIds = array_unique(array_merge(
                [(int) $event->organizer_id],
                $event->memberships()->pluck('user_id')->all()
            ));

            $timestamp = now();

            $notifications = array_map(
                fn ($recipientId) => [
                    'recipient_id' => $recipientId,
                    'plan_version_id' => $plan->id,
                    'event_type' => $nextVersion === 1 ? 'plan_created' : 'plan_updated',
                    'created_at' => $timestamp,
                    'is_read' => false,
                ],
                $recipientIds
            );

            EventNotification::query()->insert($notifications);
        });

        return to_route('events.show', [
            'event' => $event->id,
            'view' => 'plan',
        ]);
    }
}
