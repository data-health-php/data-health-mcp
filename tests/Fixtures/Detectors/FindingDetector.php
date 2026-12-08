<?php

declare(strict_types=1);

namespace DataHealth\Mcp\Tests\Fixtures\Detectors;

use DataHealth\Contracts\Detector;
use DataHealth\Mcp\Tests\Fixtures\Findings\ActionableFinding;
use DataHealth\Mcp\Tests\Fixtures\TestModel;

class FindingDetector implements Detector
{
    public function detect(): ?int
    {
        $models = TestModel::query()->where('name', 'broken')->get();
        foreach ($models as $model) {
            ActionableFinding::found($model);
        }

        return $models->count();
    }
}
