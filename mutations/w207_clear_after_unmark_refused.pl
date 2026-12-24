# W207_clear_after_unmark_refused: the clear after the learner's un-mark is read in the state the un-mark left.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~|| (!$stillcompleted && self::state_allows_progress_deletion($displayoptions, true))~;
    $to = q~|| false~;
}
s/\Q$from\E/$to/;
