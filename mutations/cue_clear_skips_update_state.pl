# CUE_clear_skips_update_state: A clear leaves core's activity completion state as it was.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);~;
    $to0 = q~derive($cm, $userid, $totalmax);~;
}
s/\Q$from0\E/$to0/;
