<?php

use App\Exceptions\DocuMindException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;

/*
 * Rules about how the code is organised. They fail the build if someone
 * (including future you) breaks a convention by accident.
 */

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('env() is only read in config files, so config:cache keeps working')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('enums live in App\\Enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('value objects are immutable')
    ->expect('App\ValueObjects')
    ->toBeReadonly()
    ->toBeFinal();

arch('actions are small final classes')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal();

arch('actions do not depend on Livewire, so they work from anywhere')
    ->expect('App\Actions')
    ->not->toUse('Livewire');

arch('models are Eloquent models')
    ->expect('App\Models')
    ->classes()
    ->toExtend(Model::class)
    ->ignoring(['App\Models\Scopes', 'App\Models\Concerns']);

arch('jobs are queued')
    ->expect('App\Jobs')
    ->toImplement(ShouldQueue::class);

arch('domain code uses strict types')
    ->expect(['App\Ai', 'App\Analytics', 'App\Attention', 'App\Insights', 'App\Reports', 'App\Invoices', 'App\Reminders', 'App\Tasks', 'App\Review', 'App\Extraction', 'App\ValueObjects', 'App\Support', 'App\Queries', 'App\Enums', 'App\Exceptions'])
    ->toUseStrictTypes();

arch('exceptions extend the DocuMind base exception')
    ->expect('App\Exceptions')
    ->classes()
    ->toExtend(DocuMindException::class)
    ->ignoring(DocuMindException::class);
