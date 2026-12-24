# L10_kept_xp_unbounded: the learner's next save stores more of the teacher's XP than counts.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~($completion, $itemmax, $keptxp);~;
    $to = q~($completion, $itemmax, $overriddenxp);~;
}
s/\Q$from\E/$to/;
