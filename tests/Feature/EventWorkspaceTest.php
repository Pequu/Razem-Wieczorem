<?php

use App\Models\Event;
use App\Models\EventNotification;
use App\Models\Proposal;
use App\Models\Term;
use App\Models\User;
use App\Support\EventWorkspaceData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createWorkspaceEventFixture(string $votingStatus = 'open'): array
{
    $organizer = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();

    $event = Event::create([
        'organizer_id' => $organizer->id,
        'name' => 'Wieczór planszówkowy',
        'description' => 'Opis startowy',
        'voting_status' => $votingStatus,
        'invitation_code' => Str::random(16),
        'short_invitation' => strtoupper(Str::random(6)),
    ]);

    $event->memberships()->create([
        'user_id' => $organizer->id,
        'role' => 'organizer',
    ]);

    $memberMembership = $event->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    $futureDate = now()->addDays(5)->format('Y-m-d');

    $term1 = Term::create([
        'event_id' => $event->id,
        'date' => $futureDate,
        'starts_at' => '18:00:00',
        'ends_at' => '21:00:00',
    ]);

    $term2 = Term::create([
        'event_id' => $event->id,
        'date' => now()->addDays(7)->format('Y-m-d'),
        'starts_at' => '19:00:00',
        'ends_at' => '22:00:00',
    ]);

    $activity1 = Proposal::create([
        'event_id' => $event->id,
        'author_id' => $organizer->id,
        'type' => 'activity',
        'name' => 'Planszówki',
    ]);

    $activity2 = Proposal::create([
        'event_id' => $event->id,
        'author_id' => $member->id,
        'type' => 'activity',
        'name' => 'Pizza',
    ]);

    $place = Proposal::create([
        'event_id' => $event->id,
        'author_id' => $organizer->id,
        'type' => 'place',
        'name' => 'Klub Planszowy',
    ]);

    return compact(
        'organizer',
        'member',
        'memberMembership',
        'outsider',
        'event',
        'term1',
        'term2',
        'activity1',
        'activity2',
        'place'
    );
}

test('dolaczenie krotkim kodem przekierowuje do widoku zaproszenia', function () {
    ['member' => $member, 'event' => $event] = createWorkspaceEventFixture();

    $this->actingAs($member)
        ->post(route('events.join.by-code'), [
            'code' => $event->short_invitation,
        ])
        ->assertRedirect(route('events.invite', ['code' => $event->invitation_code]));
});

test('dolaczenie nieistniejacym kodem zwraca blad walidacji', function () {
    ['member' => $member] = createWorkspaceEventFixture();

    $this->actingAs($member)
        ->from(route('events.index'))
        ->post(route('events.join.by-code'), [
            'code' => 'ZZZZ99',
        ])
        ->assertRedirect(route('events.index'))
        ->assertSessionHasErrors(['code']);
});

test('czlonek wydarzenia moze zapisac dostepnosci i glosy na aktywnosci oraz je zaktualizowac', function () {
    ['member' => $member, 'memberMembership' => $membership, 'event' => $event, 'term1' => $term1, 'term2' => $term2, 'activity1' => $activity1, 'activity2' => $activity2] = createWorkspaceEventFixture();

    $this->actingAs($member)
        ->patch(route('events.answers.update', ['event' => $event->id]), [
            'availabilities' => [
                ['term_id' => $term1->id, 'response' => 'available'],
                ['term_id' => $term2->id, 'response' => 'maybe'],
            ],
            'activity_ids' => [$activity1->id],
        ])
        ->assertRedirect(route('events.show', ['event' => $event->id, 'view' => 'answers']));

    $this->assertDatabaseHas('availabilities', [
        'membership_id' => $membership->id,
        'term_id' => $term1->id,
        'response' => 'available',
    ]);

    $this->assertDatabaseHas('votes', [
        'membership_id' => $membership->id,
        'proposal_id' => $activity1->id,
    ]);

    $this->actingAs($member)
        ->patch(route('events.answers.update', ['event' => $event->id]), [
            'availabilities' => [
                ['term_id' => $term1->id, 'response' => 'unavailable'],
                ['term_id' => $term2->id, 'response' => 'available'],
            ],
            'activity_ids' => [$activity2->id],
        ])
        ->assertRedirect(route('events.show', ['event' => $event->id, 'view' => 'answers']));

    $this->assertDatabaseHas('availabilities', [
        'membership_id' => $membership->id,
        'term_id' => $term1->id,
        'response' => 'unavailable',
    ]);

    $this->assertDatabaseMissing('votes', [
        'membership_id' => $membership->id,
        'proposal_id' => $activity1->id,
    ]);

    $this->assertDatabaseHas('votes', [
        'membership_id' => $membership->id,
        'proposal_id' => $activity2->id,
    ]);
});

test('zapis odpowiedzi jest zablokowany dla osoby spoza wydarzenia lub przy zamknietym glosowaniu', function () {
    ['outsider' => $outsider, 'event' => $event, 'term1' => $term1, 'activity1' => $activity1] = createWorkspaceEventFixture();

    $this->actingAs($outsider)
        ->patch(route('events.answers.update', ['event' => $event->id]), [
            'availabilities' => [
                ['term_id' => $term1->id, 'response' => 'available'],
            ],
            'activity_ids' => [$activity1->id],
        ])
        ->assertForbidden();

    ['member' => $member, 'event' => $closedEvent, 'term1' => $closedTerm, 'activity1' => $closedActivity] = createWorkspaceEventFixture('closed');

    $this->actingAs($member)
        ->patch(route('events.answers.update', ['event' => $closedEvent->id]), [
            'availabilities' => [
                ['term_id' => $closedTerm->id, 'response' => 'available'],
            ],
            'activity_ids' => [$closedActivity->id],
        ])
        ->assertForbidden();
});

test('organizator moze zatwierdzic i zaktualizowac plan tworzac kolejne wersje oraz powiadomienia', function () {
    ['organizer' => $organizer, 'member' => $member, 'event' => $event, 'term1' => $term1, 'term2' => $term2, 'activity1' => $activity1, 'place' => $place] = createWorkspaceEventFixture();

    $this->actingAs($organizer)
        ->post(route('events.plan.confirm', ['event' => $event->id]), [
            'term_id' => $term1->id,
            'activity_proposal_id' => $activity1->id,
            'place_proposal_id' => $place->id,
        ])
        ->assertRedirect(route('events.show', ['event' => $event->id, 'view' => 'plan']));

    $this->assertDatabaseHas('plan_versions', [
        'event_id' => $event->id,
        'version_number' => 1,
        'term_id' => $term1->id,
        'activity_proposal_id' => $activity1->id,
        'place_proposal_id' => $place->id,
    ]);

    $this->assertDatabaseHas('event_notifications', [
        'recipient_id' => $organizer->id,
        'event_type' => 'plan_created',
        'is_read' => false,
    ]);

    $this->assertDatabaseHas('event_notifications', [
        'recipient_id' => $member->id,
        'event_type' => 'plan_created',
        'is_read' => false,
    ]);

    $this->actingAs($organizer)
        ->post(route('events.plan.confirm', ['event' => $event->id]), [
            'term_id' => $term2->id,
            'activity_proposal_id' => $activity1->id,
            'place_proposal_id' => null,
        ])
        ->assertRedirect(route('events.show', ['event' => $event->id, 'view' => 'plan']));

    $this->assertDatabaseHas('plan_versions', [
        'event_id' => $event->id,
        'version_number' => 2,
        'term_id' => $term2->id,
        'place_proposal_id' => null,
    ]);

    expect(EventNotification::query()->where('event_type', 'plan_updated')->count())->toBe(2);
});

test('zwykly czlonek nie moze zatwierdzic planu wydarzenia', function () {
    ['member' => $member, 'event' => $event, 'term1' => $term1] = createWorkspaceEventFixture();

    $this->actingAs($member)
        ->post(route('events.plan.confirm', ['event' => $event->id]), [
            'term_id' => $term1->id,
        ])
        ->assertForbidden();
});

test('dodanie zduplikowanej aktywnosci po normalizacji wielkosci liter i spacji jest odrzucane', function () {
    ['member' => $member, 'event' => $event] = createWorkspaceEventFixture();

    $this->actingAs($member)
        ->from(route('events.show', ['event' => $event->id]))
        ->post(route('events.activities.store', ['event' => $event->id]), [
            'name' => '   planszówki   ',
        ])
        ->assertRedirect(route('events.show', ['event' => $event->id]))
        ->assertSessionHasErrors(['name']);
});

test('F3 i F6: wyniki oddzielnie zliczaja dostepnych, warunkowych, brak odpowiedzi oraz glosy tylko wsrod dostepnych', function () {
    ['organizer' => $organizer, 'member' => $member, 'event' => $event, 'term1' => $term1, 'term2' => $term2, 'activity1' => $activity1, 'activity2' => $activity2] = createWorkspaceEventFixture();

    $member2 = User::factory()->create();
    $event->memberships()->create([
        'user_id' => $member2->id,
        'role' => 'member',
    ]);

    $this->actingAs($organizer)
        ->patch(route('events.answers.update', ['event' => $event->id]), [
            'availabilities' => [
                ['term_id' => $term1->id, 'response' => 'available'],
            ],
            'activity_ids' => [$activity1->id],
        ])
        ->assertRedirect();

    $this->actingAs($member)
        ->patch(route('events.answers.update', ['event' => $event->id]), [
            'availabilities' => [
                ['term_id' => $term1->id, 'response' => 'maybe'],
            ],
            'activity_ids' => [$activity2->id],
        ])
        ->assertRedirect();

    $workspaceData = EventWorkspaceData::forEvent($event->fresh(), $organizer->id);
    $term1Results = collect($workspaceData['term_results'])->firstWhere('term_id', $term1->id);
    $term2Results = collect($workspaceData['term_results'])->firstWhere('term_id', $term2->id);

    expect($term1Results['available'])->toBe(1)
        ->and($term1Results['maybe'])->toBe(1)
        ->and($term1Results['unavailable'])->toBe(0)
        ->and($term1Results['unanswered'])->toBe(1);

    $act1Votes = collect($term1Results['activities'])->firstWhere('proposal_id', $activity1->id)['votes'];
    $act2Votes = collect($term1Results['activities'])->firstWhere('proposal_id', $activity2->id)['votes'];

    expect($act1Votes)->toBe(1)
        ->and($act2Votes)->toBe(0);

    expect($term2Results['available'])->toBe(0)
        ->and($term2Results['unanswered'])->toBe(3);
});

test('F10: lista wydarzen pokazuje tylko wydarzenia organizowane lub te do ktorych uzytkownik dolaczyl', function () {
    ['member' => $member, 'outsider' => $outsider, 'event' => $sharedEvent] = createWorkspaceEventFixture();

    $foreignEvent = Event::create([
        'organizer_id' => $outsider->id,
        'name' => 'Tajne spotkanie outsidera',
        'description' => null,
        'voting_status' => 'open',
        'invitation_code' => Str::random(16),
        'short_invitation' => strtoupper(Str::random(6)),
    ]);

    $foreignEvent->memberships()->create([
        'user_id' => $outsider->id,
        'role' => 'organizer',
    ]);

    $this->actingAs($member)
        ->get(route('events.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/index')
            ->has('events', 1)
            ->where('events.0.name', $sharedEvent->name)
        );

    $this->actingAs($outsider)
        ->get(route('events.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/index')
            ->has('events', 1)
            ->where('events.0.name', $foreignEvent->name)
        );
});

test('F1 i NF5: utworzone wydarzenie z opisem jest trwale zapisane i widoczne po ponownym pobraniu listy oraz szczegolow', function () {
    $organizer = User::factory()->create();
    $date = now()->addDays(4)->format('Y-m-d');

    $this->actingAs($organizer)
        ->post(route('events.store'), [
            'name' => 'Wyjście do kina',
            'description' => 'Seans wieczorny w centrum',
            'terms' => [
                ['date' => $date, 'starts_at' => '19:00', 'ends_at' => '21:30'],
            ],
            'activities' => ['Kino', 'Kolacja'],
        ])
        ->assertRedirect();

    $event = Event::query()->where('name', 'Wyjście do kina')->firstOrFail();

    $this->actingAs($organizer)
        ->get(route('events.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/index')
            ->has('events', 1)
            ->where('events.0.name', 'Wyjście do kina')
            ->where('events.0.description', 'Seans wieczorny w centrum')
        );

    $this->actingAs($organizer)
        ->get(route('events.show', ['event' => $event->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/show')
            ->where('event.id', $event->id)
            ->where('event.name', 'Wyjście do kina')
            ->where('event.description', 'Seans wieczorny w centrum')
        );
});