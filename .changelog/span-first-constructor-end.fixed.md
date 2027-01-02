* Fixed `Query\SpanFirst::__construct()` checking `$match` instead of `$end`, which threw a `TypeError` when `$end` was omitted and dropped `$end` when `$match` was `null`.
