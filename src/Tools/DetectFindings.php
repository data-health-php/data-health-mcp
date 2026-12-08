<?php

declare(strict_types=1);

namespace DataHealth\Mcp\Tools;

use DataHealth\Jobs\DetectFinding;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(false)]
#[IsDestructive]
class DetectFindings extends FindingTool
{
    protected string $name = 'detect_findings';

    protected string $description = 'Run detection synchronously for one registered finding key, ignoring its Async attribute. Can create or reopen findings and trigger application-defined automatic verification or resolution. Requires explicit detection authorization for the full detector scope.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'finding' => $schema->string()->description('One registered finding key from list_finding_types.')->required(),
        ];
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->access->authorize($request, 'detect');
        $arguments = $request->validate(['finding' => ['required', 'string', 'min:1']]);
        $key = $arguments['finding'];

        if (! $this->registry->all()->has($key)) {
            throw ValidationException::withMessages(['finding' => 'The finding key is not registered.']);
        }

        $class = $this->registry->detectable()->get($key);

        if ($class === null) {
            return Response::error('This finding does not support detection.');
        }

        (new DetectFinding($class))->handle();

        return Response::structured(['outcome' => 'completed', 'finding' => $key]);
    }
}
