# OLD_own_clear_owned_log: A learner clears their own result in an interaction whose type keeps its own log rows.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (util::is_log_owned_type((string) $item->type)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
