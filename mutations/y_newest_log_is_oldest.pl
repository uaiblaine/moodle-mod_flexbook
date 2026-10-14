# Y_newest_log_is_oldest: A replace updates the oldest duplicate log instead of the newest.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'timemodified DESC, id DESC', '*', 0, 1);~;
    $to = q~'timemodified ASC, id ASC', '*', 0, 1);~;
}
s/\Q$from\E/$to/;
