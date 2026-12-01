<?php

// Each SWE-style task owns a tiny repository, a hidden unittest module and a
// reference unified diff under resources/swe/<task key>. Hidden tests are never
// included in the prompt sent to a model.
$swe = static function (string $key, string $name, string $level, string $category, int $cases, string $prompt): array {
    $base = __DIR__.'/../resources/swe/'.$key;
    $repo = [];
    foreach (glob($base.'/repo/*') ?: [] as $file) {
        if (is_file($file)) {
            $repo[basename($file)] = file_get_contents($file);
        }
    }

    return [
        'name' => $name, 'level' => $level, 'category' => $category,
        'language' => 'swe', 'cases' => $cases, 'prompt' => $prompt,
        'repo' => $repo,
        'tests' => file_get_contents($base.'/tests.py'),
        'solution' => file_get_contents($base.'/solution.patch'),
    ];
};

return [
    'swe_retry' => $swe(
        'swe_retry', 'Retry helper off-by-one', 'Hard', 'Bug fix', 5,
        'retry.py calls an operation one time too few, so even a single allowed attempt raises instead of returning a value. Fix retry_call so it makes at most `attempts` calls, returns the first successful value, and raises the last exception only after all attempts are used (or immediately for zero or negative attempts). Keep the public signature unchanged.',
    ),
    'swe_cart' => $swe(
        'swe_cart', 'Cart total ignores quantity', 'Medium', 'Bug fix', 4,
        'cart_total in cart.py adds unit prices and ignores Item.quantity. Fix it so every line contributes price times quantity, the optional discount is subtracted, and the total never goes below zero. Keep the Item dataclass and cart_total signature unchanged.',
    ),
];
