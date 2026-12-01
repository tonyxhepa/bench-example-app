<?php

return [
    'py_schedule' => [
        'name' => 'Dependency build scheduler', 'level' => 'Expert', 'category' => 'Topological scheduling',
        'language' => 'python', 'cases' => 6,
        'prompt' => 'Read one JSON object from stdin with durations (node names mapped to nonnegative integer durations) and edges ([prerequisite, dependent] pairs). All edge endpoints exist. Deduplicate edges. With unlimited parallel workers, compute each node\'s earliest start and finish after all prerequisites finish. Include isolated and zero-duration nodes. Output JSON rows [node, start, finish] sorted by node. If any cycle exists, output {"error":"cycle"} instead. Empty input graph returns [].',
        'solution' => file_get_contents(__DIR__.'/../resources/python/schedule.py'),
    ],
    'py_intervals' => [
        'name' => 'Concurrent interval analyzer', 'level' => 'Hard', 'category' => 'Sweep line',
        'language' => 'python', 'cases' => 6,
        'prompt' => 'Read a JSON array of [room, start, end] bookings from stdin; start and end are integers with start < end. Bookings occupy [start,end). For each room output [room, peak concurrency, earliest peak tick, total duration at peak], sorted by room. Sum the durations of ALL peak periods, even disjoint ones. Duplicate bookings count separately; process simultaneous arrivals and departures together. Empty input returns []. Use an event sweep, not iteration over every tick. Print only JSON.',
        'solution' => file_get_contents(__DIR__.'/../resources/python/intervals.py'),
    ],
    'py_ledger' => [
        'name' => 'Idempotent transfer ledger', 'level' => 'Hard', 'category' => 'Stateful reconciliation',
        'language' => 'python', 'cases' => 6,
        'prompt' => 'Read JSON with balances (account names to nonnegative integer cents) and transfers ([id, source, target, integer amount] rows) from stdin. Process in input order. Only the first occurrence of each id counts, even if rejected; ignore later duplicates entirely. Reject transfers with unknown accounts, amount <= 0, or insufficient source balance. Otherwise debit source and credit target atomically. A self-transfer is valid only if the same validations pass, and leaves the balance unchanged. Output {"balances": [[account, balance], ...], "rejected": [id, ...]}; sort balances by account and retain rejection order. Print only JSON.',
        'solution' => file_get_contents(__DIR__.'/../resources/python/ledger.py'),
    ],
];
