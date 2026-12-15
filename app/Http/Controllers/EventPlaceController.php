<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventPlaceController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $isOrganizer = (int) $event->organizer_id === $userId;
        $isMember = $event->memberships()->where('user_id', $userId)->exists();

        abort_unless($isOrganizer || $isMember, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $normalize = fn (string $value): string => preg_replace('/\s+/u', ' ', trim($value));
        $name = trim($normalize($data['name']));
        $description = trim($data['description'] ?? '');

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Podaj nazwę miejsca.']);
        }

        DB::transaction(function () use ($event, $userId, $name, $description, $normalize): void {
            $lockedEvent = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            abort_unless($lockedEvent->voting_status === 'open', 403);

            $exists = $lockedEvent->proposals()
                ->where('type', 'place')
                ->pluck('name')
                ->contains(fn ($existing) => mb_strtolower(trim($normalize($existing)), 'UTF-8') === mb_strtolower($name, 'UTF-8'));

            if ($exists) {
                throw ValidationException::withMessages(['name' => 'Takie miejsce jest już na liście.']);
            }

            $lockedEvent->proposals()->create([
                'author_id' => $userId,
                'type' => 'place',
                'name' => $name,
                'description' => $description === '' ? null : $description,
            ]);
        });

        $fromPlan = $isOrganizer && $request->query('view') === 'plan';

        return to_route('events.show', [
            'event' => $event->id,
            'view' => $fromPlan ? 'plan' : 'answers',
            ...($fromPlan ? ['edit' => 1] : []),
        ])->with('success', 'Dodano propozycję miejsca.');
    }
}
