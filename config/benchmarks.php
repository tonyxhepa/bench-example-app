<?php

return [
    'worker_timeout' => max(55, (int) env('BENCH_OLLAMA_TIMEOUT', 180), (int) env('BENCH_OMLX_TIMEOUT', 180), (int) env('BENCH_MTPLX_TIMEOUT', 180), (int) env('BENCH_SWE_TIMEOUT', 60)) + 80,
    'openrouter_key' => env('BENCH_OPENROUTER_KEY'),
    'opencode_binary' => env('BENCH_OPENCODE_BINARY', 'opencode'),
    'omlx_url' => env('BENCH_OMLX_URL', 'http://127.0.0.1:8000/v1'),
    'mtplx_url' => env('BENCH_MTPLX_URL', 'http://127.0.0.1:8000/v1'),
    'omlx_key' => env('BENCH_OMLX_KEY'),
    'mtplx_key' => env('BENCH_MTPLX_KEY'),
    'omlx_timeout' => env('BENCH_OMLX_TIMEOUT', 180),
    'mtplx_timeout' => env('BENCH_MTPLX_TIMEOUT', 180),
    'omlx_max_tokens' => env('BENCH_OMLX_MAX_TOKENS', 4096),
    'mtplx_max_tokens' => env('BENCH_MTPLX_MAX_TOKENS', 4096),
    'ollama_url' => env('BENCH_OLLAMA_URL', 'http://127.0.0.1:11434'),
    'ollama_timeout' => env('BENCH_OLLAMA_TIMEOUT', 180),
    'ollama_max_tokens' => env('BENCH_OLLAMA_MAX_TOKENS', 4096),
    'python_sandbox' => env('BENCH_PYTHON_SANDBOX', PHP_OS_FAMILY === 'Darwin' ? 'native' : 'docker'),
    'docker' => env('BENCH_DOCKER', 'docker'),
    'python_image' => env('BENCH_PYTHON_IMAGE', 'python:3.12-alpine'),
    'python' => env('BENCH_PYTHON', 'python3'),
    'swe_timeout' => env('BENCH_SWE_TIMEOUT', 60),
    'models' => [
        'claude' => ['name' => 'Claude Sonnet 4', 'provider' => 'OpenRouter', 'family' => 'Anthropic', 'id' => 'anthropic/claude-sonnet-4', 'input' => 3, 'output' => 15],
        'gpt' => ['name' => 'GPT-4.1', 'provider' => 'OpenRouter', 'family' => 'OpenAI', 'id' => 'openai/gpt-4.1', 'input' => 2, 'output' => 8],
        'gemini' => ['name' => 'Gemini 2.5 Pro', 'provider' => 'OpenRouter', 'family' => 'Google', 'id' => 'google/gemini-2.5-pro', 'input' => 1.25, 'output' => 10],
        'deepseek' => ['name' => 'DeepSeek V3', 'provider' => 'OpenRouter', 'family' => 'DeepSeek', 'id' => 'deepseek/deepseek-chat-v3-0324', 'input' => 0.27, 'output' => 1.1],
        'oc-deepseek' => ['name' => 'DeepSeek V4.1 Flash Free', 'provider' => 'OpenCode', 'family' => 'DeepSeek', 'id' => 'opencode/deepseek-v4.1-flash-free', 'input' => 0, 'output' => 0],
        'oc-mimo' => ['name' => 'MiMo V2.6 Flash Free', 'provider' => 'OpenCode', 'family' => 'Xiaomi', 'id' => 'opencode/mimo-v2.6-flash-free', 'input' => 0, 'output' => 0],
        'oc-nemotron' => ['name' => 'Nemotron 3.5 Lightning Free', 'provider' => 'OpenCode', 'family' => 'NVIDIA', 'id' => 'opencode/nemotron-3.5-lightning-free', 'input' => 0, 'output' => 0],
        'ollama' => ['name' => env('BENCH_OLLAMA_MODEL', 'qwen2.5-coder:7b'), 'provider' => 'Ollama', 'family' => 'Local model', 'id' => env('BENCH_OLLAMA_MODEL', 'qwen2.5-coder:7b'), 'input' => 0, 'output' => 0],
        'omlx' => ['name' => 'oMLX', 'provider' => 'oMLX', 'family' => 'Local model', 'id' => '', 'input' => 0, 'output' => 0],
        'mtplx' => ['name' => 'MTPLX', 'provider' => 'MTPLX', 'family' => 'Local model', 'id' => '', 'input' => 0, 'output' => 0],
        'reference' => ['name' => 'Reference solution', 'provider' => 'Built-in', 'family' => 'Reference runner', 'id' => 'reference-sql-v1', 'input' => 0, 'output' => 0],
    ],
    'schemas' => [
        'orders' => 'CREATE TABLE orders (id INTEGER PRIMARY KEY, customer TEXT NOT NULL, region TEXT NOT NULL, amount INTEGER NOT NULL, status TEXT NOT NULL);',
        'bookings' => 'CREATE TABLE bookings (id INTEGER PRIMARY KEY, room TEXT NOT NULL, starts INTEGER NOT NULL, ends INTEGER NOT NULL CHECK (ends > starts));',
        'dependencies' => 'CREATE TABLE dependencies (prerequisite TEXT NOT NULL, dependent TEXT NOT NULL, delay INTEGER NOT NULL CHECK (delay > 0), PRIMARY KEY (prerequisite, dependent));',
        'purchases' => 'CREATE TABLE purchases (id INTEGER PRIMARY KEY, customer TEXT NOT NULL, day INTEGER NOT NULL, amount INTEGER NOT NULL);',
    ],
    'tasks' => [
        ...require __DIR__.'/benchmark_python.php',
        ...require __DIR__.'/benchmark_swe.php',
        ...require __DIR__.'/benchmark_advanced.php',
        'revenue' => [
            'name' => 'Revenue by region', 'level' => 'Easy', 'category' => 'Aggregation',
            'prompt' => 'Return region and total amount for paid orders only, grouped by region. Order by total descending, then region ascending.',
            'solution' => "SELECT region, SUM(amount) AS total FROM orders WHERE status = 'paid' GROUP BY region ORDER BY total DESC, region",
        ],
        'repeat' => [
            'name' => 'Repeat customers', 'level' => 'Medium', 'category' => 'Filtering',
            'prompt' => 'Find customers with at least two paid orders. Return the customer and number of paid orders, ordered by count descending and then customer ascending.',
            'solution' => "SELECT customer, COUNT(*) AS n FROM orders WHERE status = 'paid' GROUP BY customer HAVING COUNT(*) >= 2 ORDER BY n DESC, customer",
        ],
        'latest' => [
            'name' => 'Latest customer order', 'level' => 'Medium', 'category' => 'Window functions',
            'prompt' => 'Return customer, id, and amount for the most recent order of each customer. Larger ids are newer. Sort by customer ascending.',
            'solution' => 'SELECT customer, id, amount FROM (SELECT *, ROW_NUMBER() OVER (PARTITION BY customer ORDER BY id DESC) AS seq FROM orders) WHERE seq = 1 ORDER BY customer',
        ],
        'ranking' => [
            'name' => 'Regional sales ranking', 'level' => 'Hard', 'category' => 'Ranking',
            'prompt' => 'For each region, rank customers by total paid amount descending using dense ranks. Return region, customer, total paid amount, and rank. Order by region, rank, then customer ascending.',
            'solution' => "SELECT region, customer, SUM(amount) AS total, DENSE_RANK() OVER (PARTITION BY region ORDER BY SUM(amount) DESC) AS pos FROM orders WHERE status = 'paid' GROUP BY region, customer ORDER BY region, pos, customer",
        ],
        'coverage' => [
            'name' => 'Merge booking intervals', 'level' => 'Hard', 'category' => 'Interval merging', 'table' => 'bookings',
            'prompt' => 'Each booking occupies [starts, ends). For each room, merge all overlapping or touching bookings into maximal uninterrupted intervals. Return room, start, end, and the number of original bookings in each interval. Order by room, then start.',
            'solution' => <<<'SQL'
                WITH boundaries AS (
                    SELECT *, MAX(ends) OVER (
                        PARTITION BY room ORDER BY starts, id
                        ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                    ) AS prior_end FROM bookings
                ), islands AS (
                    SELECT *, SUM(CASE WHEN prior_end IS NULL OR starts > prior_end THEN 1 ELSE 0 END)
                        OVER (PARTITION BY room ORDER BY starts, id) AS island
                    FROM boundaries
                )
                SELECT room, MIN(starts), MAX(ends), COUNT(*) FROM islands
                GROUP BY room, island ORDER BY room, MIN(starts)
                SQL,
        ],
        'streak' => [
            'name' => 'Longest purchase streak', 'level' => 'Hard', 'category' => 'Gaps and islands', 'table' => 'purchases',
            'prompt' => 'A customer is active on every integer day with one or more purchases, including zero-amount purchases. Find each customer’s longest streak of consecutive active days. Break ties by earliest start. Return customer, first day, last day, and streak length, ordered by customer.',
            'solution' => <<<'SQL'
                WITH days AS (
                    SELECT DISTINCT customer, day FROM purchases
                ), islands AS (
                    SELECT *, day - ROW_NUMBER() OVER (PARTITION BY customer ORDER BY day) AS island
                    FROM days
                ), streaks AS (
                    SELECT customer, MIN(day) AS first_day, MAX(day) AS last_day, COUNT(*) AS length
                    FROM islands GROUP BY customer, island
                ), ranked AS (
                    SELECT *, ROW_NUMBER() OVER (PARTITION BY customer ORDER BY length DESC, first_day) AS position
                    FROM streaks
                )
                SELECT customer, first_day, last_day, length FROM ranked WHERE position = 1 ORDER BY customer
                SQL,
        ],
        'prerequisites' => [
            'name' => 'Transitive prerequisites', 'level' => 'Hard', 'category' => 'Graph traversal', 'table' => 'dependencies',
            'prompt' => 'The dependencies form a directed acyclic graph. For each dependent, find every distinct direct or indirect prerequisite and its minimum distance in edges. Ignore delay. Return dependent, prerequisite, and distance, sorted by dependent then prerequisite.',
            'solution' => <<<'SQL'
                WITH RECURSIVE paths(prerequisite, dependent, hops) AS (
                    SELECT prerequisite, dependent, 1 FROM dependencies
                    UNION
                    SELECT p.prerequisite, d.dependent, p.hops + 1
                    FROM paths p JOIN dependencies d ON d.prerequisite = p.dependent
                )
                SELECT dependent, prerequisite, MIN(hops) FROM paths
                GROUP BY dependent, prerequisite ORDER BY dependent, prerequisite
                SQL,
        ],
        'occupancy' => [
            'name' => 'Peak room occupancy', 'level' => 'Expert', 'category' => 'Sweep line', 'table' => 'bookings',
            'prompt' => 'Each booking occupies [starts, ends). For each room, consider the intervals between consecutive distinct booking boundary ticks (all starts and ends). Occupancy during an interval beginning at t is the number of bookings with starts <= t and ends > t. Find the peak interval occupancy for each room. Keep every interval at the room’s peak. Over those rows compute MIN(start_tick) and SUM(duration) independently: the sum includes later peak intervals too. Duration is next tick minus start tick. Return room, peak occupancy, earliest peak tick, and total peak duration, ordered by room. Write one complete SQLite WITH ... SELECT statement. Include every common table expression in the answer. The interval rows should expose the room, start tick, duration, and occupancy for use by the final aggregation.',
            'solution' => <<<'SQL'
                WITH events AS (
                    SELECT room, starts AS tick, 1 AS delta FROM bookings
                    UNION ALL SELECT room, ends, -1 FROM bookings
                ), changes AS (
                    SELECT room, tick, SUM(delta) AS delta FROM events GROUP BY room, tick
                ), spans AS (
                    SELECT room, tick, SUM(delta) OVER (PARTITION BY room ORDER BY tick) AS occupied,
                        LEAD(tick) OVER (PARTITION BY room ORDER BY tick) - tick AS duration
                    FROM changes
                ), peaks AS (
                    SELECT *, MAX(occupied) OVER (PARTITION BY room) AS peak FROM spans
                )
                SELECT room, peak, MIN(tick), SUM(duration) FROM peaks
                WHERE occupied = peak GROUP BY room, peak ORDER BY room
                SQL,
        ],
        'critical_paths' => [
            'name' => 'Critical build paths', 'level' => 'Expert', 'category' => 'Weighted graphs', 'table' => 'dependencies',
            'prompt' => 'In this directed acyclic graph, each edge adds its delay to a build path. Sources have no incoming edges and terminal targets have no outgoing edges. For each terminal target, return its name, the greatest total delay from any source, and the number of distinct source-to-target paths tied at that delay. Sort by target.',
            'solution' => <<<'SQL'
                WITH RECURSIVE paths(node, elapsed) AS (
                    SELECT DISTINCT prerequisite, 0 FROM dependencies AS d
                    WHERE NOT EXISTS (SELECT 1 FROM dependencies WHERE dependent = d.prerequisite)
                    UNION ALL
                    SELECT d.dependent, p.elapsed + d.delay FROM paths p
                    JOIN dependencies d ON d.prerequisite = p.node
                ), terminals AS (
                    SELECT node, elapsed, MAX(elapsed) OVER (PARTITION BY node) AS longest
                    FROM paths WHERE NOT EXISTS (SELECT 1 FROM dependencies WHERE prerequisite = paths.node)
                )
                SELECT node, longest, COUNT(*) FROM terminals
                WHERE elapsed = longest GROUP BY node, longest ORDER BY node
                SQL,
        ],
        'median' => [
            'name' => 'Rolling spending median', 'level' => 'Expert', 'category' => 'Rolling statistics', 'table' => 'purchases',
            'prompt' => 'Sum purchases per customer and integer day. For each active customer-day D, find the median of that customer’s daily totals on active days from D−6 through D inclusive. Skip missing days, include zero totals, and average the middle two values for even counts. Return customer, day, and median, ordered by customer then day.',
            'solution' => <<<'SQL'
                WITH daily AS (
                    SELECT customer, day, SUM(amount) AS spend FROM purchases GROUP BY customer, day
                ), ranked AS (
                    SELECT d.customer, d.day, h.spend,
                        ROW_NUMBER() OVER (PARTITION BY d.customer, d.day ORDER BY h.spend, h.day) AS position,
                        COUNT(*) OVER (PARTITION BY d.customer, d.day) AS size
                    FROM daily d JOIN daily h ON h.customer = d.customer AND h.day BETWEEN d.day - 6 AND d.day
                )
                SELECT customer, day, AVG(spend) FROM ranked
                WHERE position IN ((size + 1) / 2, (size + 2) / 2)
                GROUP BY customer, day ORDER BY customer, day
                SQL,
        ],
    ],
];
