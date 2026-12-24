# L37_unmark_forgets_the_share: the learner's un-mark forgets the share of the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$tombstone['overriddenPercent'] = $keptshare;~;
    $to = q~$tombstone['overriddenPercent'] = null;~;
}
s/\Q$from\E/$to/;
