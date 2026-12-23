# CD_no_completion_after_commit: Re-derive no activity completion after a merge.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);~;
    $to0 = q~derive($cm, $userid, $totalmax);~;
}
s/\Q$from0\E/$to0/;
