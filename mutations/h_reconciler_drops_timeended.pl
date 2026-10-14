# H_reconciler_drops_timeended: The reached-the-end instant of a removed row is dropped.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($timeended > 0) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
