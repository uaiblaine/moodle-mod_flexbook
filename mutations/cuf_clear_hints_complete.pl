# CUF_clear_hints_complete: A clear tells core the activity is complete, so update_state() keeps a completion.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);~;
    $to0 = q~derive($cm, $userid, $totalmax, COMPLETION_COMPLETE);~;
}
s/\Q$from0\E/$to0/;
