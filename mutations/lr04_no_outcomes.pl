# LR04_no_outcomes: no outcome is rated from a learner's progress.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~            outcome_mapping::rate_user('flexbook', $instanceid, $userid, $items, $details, $completed);
~;
    $to0 = q~~;
}
s/\Q$from0\E/$to0/;
