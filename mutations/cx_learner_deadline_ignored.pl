# CX_learner_deadline_ignored: The deadline is checked only between windows.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                if (($sweep->late)()) {
                    return self::cursor_before(~;
    $to = q~                if (false) {
                    return self::cursor_before(~;
}
s/\Q$from\E/$to/;
