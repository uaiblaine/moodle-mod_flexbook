# CUG_unmark_drops_detail: An un-mark through the save drops the detail instead of leaving a tombstone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            } else if ($tombstone) {~;
    $to = q~            } else if (false) {~;
}
s/\Q$from\E/$to/;
