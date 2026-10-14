# BI_deletion_ignores_tracking: A learner clears a manually tracked interaction the player offers no control for.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (empty($item->hascompletion) || in_array($item->completiontracking, ['manual', 'none'], true)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
