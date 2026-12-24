# AYB_failed_completion_not_complete: The learner's own clear reads an activity completed as failed as not yet complete.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return (int) $completion->get_data($cm, false, $userid)->completionstate !== COMPLETION_INCOMPLETE;~;
    $to = q~        $state = (int) $completion->get_data($cm, false, $userid)->completionstate;
        return in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);~;
}
s/\Q$from\E/$to/;
