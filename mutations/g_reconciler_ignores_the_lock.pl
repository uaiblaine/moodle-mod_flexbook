# G_reconciler_ignores_the_lock: The reconciler merges a pair whose learner lock it could not take.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!$dryrun && !$lock) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
