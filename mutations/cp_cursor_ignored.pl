# CP_cursor_ignored: The next run ignores the stored cursor.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (is_array($state) && isset($state['start'], $state['since'], $state['t'], $state['id'])) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
