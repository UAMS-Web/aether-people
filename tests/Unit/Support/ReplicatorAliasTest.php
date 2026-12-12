<?php

declare(strict_types=1);

use UAMSWeb\Aether\Shared\Support\ReplicatorSetMeta;
use UAMSWeb\Aether\Shared\Support\ReplicatorVueSet;

it('resolves the old replicator class names to the shared classes', function (string $old, string $shared): void {
    expect(class_exists($old))->toBeTrue()
        ->and(is_a($old, $shared, true))->toBeTrue();
})->with([
    'set meta' => ['UAMSWeb\Aether\People\Support\ReplicatorSetMeta', ReplicatorSetMeta::class],
    'vue set' => ['UAMSWeb\Aether\People\Support\ReplicatorVueSet', ReplicatorVueSet::class],
]);
