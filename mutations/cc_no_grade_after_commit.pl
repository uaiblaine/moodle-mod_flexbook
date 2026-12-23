# CC_no_grade_after_commit: Write nothing after a merge.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~        learner_results::derive($cm, $userid, $totalmax, COMPLETION_UNKNOWN);
~;
    $to0 = q~~;
}
s/\Q$from0\E/$to0/;
