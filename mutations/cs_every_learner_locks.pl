# CS_every_learner_locks: Every learner of a window takes the lock and is re-read, duplicated or not.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!isset($dupes[$key]) || isset($handled[$key])) {~;
    $to = q~if (isset($handled[$key])) {~;
}
s/\Q$from\E/$to/;
