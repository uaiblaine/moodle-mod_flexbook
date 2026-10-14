# CY_cursor_after_window: A mid-window stop resumes after the whole window.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return self::cursor_before($window, $firstrow, $cursor);~;
    $to = q~return self::position($last);~;
}
s/\Q$from\E/$to/;
