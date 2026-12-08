<?php

declare(strict_types=1);

use DataHealth\Enums\RecordStatus;
use DataHealth\Mcp\DataHealthServer;
use DataHealth\Mcp\Tests\Fixtures\FindingPolicy;
use DataHealth\Mcp\Tests\Fixtures\Findings\ActionableFinding;
use DataHealth\Mcp\Tests\Fixtures\TestModel;
use DataHealth\Mcp\Tools\DetectFindings;
use DataHealth\Models\FindingRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Gate::policy(FindingRecord::class, FindingPolicy::class);
});

it('runs one registered detector synchronously and persists findings', function (string $detector) {
    Queue::fake();
    config()->set('test.detector', $detector);
    $broken = TestModel::create(['name' => 'broken']);
    TestModel::create(['name' => 'correct']);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])
        ->assertHasNoErrors()
        ->assertStructuredContentPath('outcome', 'completed')
        ->assertStructuredContentPath('finding', 'ActionableFinding');

    $record = FindingRecord::query()->sole();
    expect($record->model_id)->toBe($broken->id)
        ->and($record->key)->toBe('ActionableFinding')
        ->and($record->status)->toBe(RecordStatus::Active);
    Queue::assertNothingPushed();
})->with(['inline', 'callback', 'handler']);

it('reports successful completion when detection finds no problems', function () {
    TestModel::create(['name' => 'correct']);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])
        ->assertHasNoErrors()->assertStructuredContentPath('outcome', 'completed');

    expect(FindingRecord::query()->count())->toBe(0);
});

it('requires explicit detection permission before executing application code', function () {
    TestModel::create(['name' => 'broken']);
    config()->set('test.detect', false);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])
        ->assertHasErrors(['not authorized']);

    expect(FindingRecord::query()->count())->toBe(0);
});

it('denies detection when the policy has no detect ability', function () {
    TestModel::create(['name' => 'broken']);
    Gate::policy(FindingRecord::class, stdClass::class);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])
        ->assertHasErrors(['not authorized']);

    expect(FindingRecord::query()->count())->toBe(0);
});

it('accepts only an explicit registered finding key', function (array $arguments) {
    TestModel::create(['name' => 'broken']);

    DataHealthServer::tool(DetectFindings::class, $arguments)->assertHasErrors();

    expect(FindingRecord::query()->count())->toBe(0);
})->with([
    'missing key' => [[]],
    'empty key' => [['finding' => '']],
    'wrong type' => [['finding' => []]],
    'unregistered key' => [['finding' => 'Unknown']],
    'class name' => [['finding' => ActionableFinding::class]],
]);

it('rejects registered findings that do not support detection', function () {
    DataHealthServer::tool(DetectFindings::class, ['finding' => 'BasicFinding'])
        ->assertHasErrors(['does not support detection']);
});

it('does not disclose detector exception details or report a successful run', function () {
    config()->set('test.detection_fails', true);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])
        ->assertHasErrors(['could not be completed'])->assertDontSee('secret detection credentials');
});

it('deduplicates repeat detection and reopens a resolved occurrence', function () {
    $model = TestModel::create(['name' => 'broken']);
    $record = ActionableFinding::found($model);
    $record->update(['status' => RecordStatus::Resolved]);

    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])->assertHasNoErrors();
    DataHealthServer::tool(DetectFindings::class, ['finding' => 'ActionableFinding'])->assertHasNoErrors();

    expect(FindingRecord::query()->count())->toBe(1)
        ->and($record->refresh()->status)->toBe(RecordStatus::Active);
});
