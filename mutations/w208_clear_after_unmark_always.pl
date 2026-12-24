# W208_clear_after_unmark_always: the after-completion option clears an interaction still completed.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~|| (!$stillcompleted && self::~;
    $to = q~|| (self::~;
}
s/\Q$from\E/$to/;
