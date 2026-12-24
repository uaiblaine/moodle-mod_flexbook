# L36_teachers_xp_reads_as_full: a teacher's partial XP reads as all of a lowered worth at the learner's next save.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$itemmax, $overriddenxp, $keptshare);~;
    $to = q~$itemmax, $overriddenxp);~;
}
s/\Q$from\E/$to/;
