# LR06_unmark_hints_complete: an un-mark tells core the activity is complete, so its completion stays.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~            $updatestate ? ($markdone ? COMPLETION_COMPLETE : COMPLETION_UNKNOWN) : null~;
    $to0 = q~            $updatestate ? COMPLETION_COMPLETE : null~;
}
s/\Q$from0\E/$to0/;
