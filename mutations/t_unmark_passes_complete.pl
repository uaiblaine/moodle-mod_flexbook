# T_unmark_passes_complete: An un-mark tells core the activity is complete, so it never regresses.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$markdone ? COMPLETION_COMPLETE : COMPLETION_UNKNOWN~;
    $to = q~COMPLETION_COMPLETE~;
}
s/\Q$from\E/$to/;
