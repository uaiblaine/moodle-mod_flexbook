# CZ_until_ignored: The incremental walk goes past the end of its period.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'until' => $since > 0 ? ((int) $options['until'] ?: time()) : 0,~;
    $to = q~'until' => $since > 0 ? PHP_INT_MAX : 0,~;
}
s/\Q$from\E/$to/;
