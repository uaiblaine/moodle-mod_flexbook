# UMG_unmark_keeps_log: A learner's un-mark posted with details deletes the learner's log rows again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$completion->hasDetails && ($markdone || $deletelog)~;
    $to = q~$completion->hasDetails~;
}
s/\Q$from\E/$to/;
