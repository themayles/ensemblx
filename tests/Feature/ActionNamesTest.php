<?php

/**
 * Livewire runs wire:click in the browser, where some names already mean
 * something to JavaScript. A button calling one of them never reaches the
 * server (the Home invitation's Join button did nothing because of this).
 */
test('no button calls an action that JavaScript already uses', function () {
    $taken = [
        'at', 'concat', 'copyWithin', 'entries', 'every', 'fill', 'filter', 'find', 'findIndex', 'findLast',
        'findLastIndex', 'flat', 'flatMap', 'forEach', 'includes', 'indexOf', 'join', 'keys', 'lastIndexOf',
        'map', 'pop', 'push', 'reduce', 'reduceRight', 'reverse', 'shift', 'slice', 'some', 'sort', 'splice',
        'toLocaleString', 'toReversed', 'toSorted', 'toSpliced', 'toString', 'unshift', 'values', 'with',
        'constructor', 'hasOwnProperty', 'isPrototypeOf', 'propertyIsEnumerable', 'valueOf',
    ];

    $clashes = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));

    foreach ($files as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        preg_match_all('/wire:click(?:\.[\w.-]+)?="\s*(\w+)/', file_get_contents($file->getPathname()), $matches);

        foreach (array_intersect($matches[1], $taken) as $name) {
            $clashes[] = $file->getFilename().': '.$name;
        }
    }

    expect($clashes)->toBe([]);
});
