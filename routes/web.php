<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventPlaceController;
use App\Http\Controllers\EventWorkspaceController;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {

    Route::inertia('/dashboard', 'dashboard')
        ->middleware('verified')
        ->name('dashboard');

    Route::get('/events', [EventController::class, 'index'])
        ->name('events.index');

    Route::get('/events/create', [EventController::class, 'create'])
        ->name('events.create');

    Route::post('/events', [EventController::class, 'store'])
        ->name('events.store');

    Route::get('/events/{event}/created', [EventController::class, 'created'])
        ->whereNumber('event')
        ->name('events.created');

    Route::get('/events/invite/{code}', [EventController::class, 'invite'])
        ->name('events.invite');

    Route::post('/events/invite/{code}/join', [EventController::class, 'join'])
        ->name('events.join');

    Route::get('/events/{event}', [EventController::class, 'show'])
        ->whereNumber('event')
        ->name('events.show');

    Route::patch(
        '/events/{event}/description',
        [EventController::class, 'updateDescription']
    )->whereNumber('event')->name('events.description.update');

    Route::post(
        '/events/{event}/terms',
        [EventController::class, 'addTerms']
    )->whereNumber('event')->name('events.terms.store');

    Route::patch(
        '/events/{event}/availabilities',
        [EventController::class, 'updateAvailabilities']
    )->whereNumber('event')->name('events.availabilities.update');

    Route::post(
        '/events/{event}/activities',
        [EventController::class, 'addActivity']
    )->whereNumber('event')->name('events.activities.store');

    Route::post('/events/{event}/places', [EventPlaceController::class, 'store'])
        ->whereNumber('event')
        ->name('events.places.store');

    Route::post('/events/join-by-code', [EventWorkspaceController::class, 'joinByCode'])
        ->middleware('throttle:10,1')
        ->name('events.join.by-code');

    Route::patch('/events/{event}/answers', [EventWorkspaceController::class, 'updateAnswers'])
        ->whereNumber('event')
        ->name('events.answers.update');

    Route::post('/events/{event}/plan', [EventWorkspaceController::class, 'confirmPlan'])
        ->whereNumber('event')
        ->name('events.plan.confirm');
});

require __DIR__.'/settings.php';