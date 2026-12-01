<?php

return [
    'sessions' => [
        'name' => 'Customer purchase sessions', 'level' => 'Expert', 'category' => 'Sessionization', 'table' => 'purchases',
        'prompt' => 'Aggregate purchases into active customer-days, including zero amounts. Consecutive active days belong to the same session when the gap is at most 2 days; a gap greater than 2 starts a new session. Return customer, session start day, end day, number of distinct active days, and total amount. Sort by customer then session start.',
        'solution' => <<<'SQL'
            WITH daily AS (
                SELECT customer, day, SUM(amount) AS amount FROM purchases GROUP BY customer, day
            ), previous AS (
                SELECT *, LAG(day) OVER (PARTITION BY customer ORDER BY day) AS prior FROM daily
            ), sessions AS (
                SELECT *, SUM(CASE WHEN prior IS NULL OR day - prior > 2 THEN 1 ELSE 0 END)
                    OVER (PARTITION BY customer ORDER BY day) AS session FROM previous
            )
            SELECT customer, MIN(day), MAX(day), COUNT(*), SUM(amount)
            FROM sessions GROUP BY customer, session ORDER BY customer, MIN(day)
            SQL,
    ],
    'booking_gaps' => [
        'name' => 'Internal room availability', 'level' => 'Hard', 'category' => 'Interval complements', 'table' => 'bookings',
        'prompt' => 'Bookings occupy [starts,ends). For each room return every maximal positive-length gap between its first booking start and last booking end. Nested, overlapping and touching bookings leave no gap. Return room, gap start, gap end, and duration, sorted by room then gap start. Rooms without gaps produce no rows.',
        'solution' => <<<'SQL'
            WITH boundaries AS (
                SELECT *, MAX(ends) OVER (PARTITION BY room ORDER BY starts, id
                    ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING) AS prior_end
                FROM bookings
            )
            SELECT room, prior_end, starts, starts - prior_end FROM boundaries
            WHERE starts > prior_end ORDER BY room, prior_end
            SQL,
    ],
];
