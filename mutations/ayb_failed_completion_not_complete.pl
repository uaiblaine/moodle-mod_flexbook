# AYB_failed_completion_not_complete: The learner's own clear reads an activity completed as failed as not yet complete.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $completed = (int) $state->completionstate !== COMPLETION_INCOMPLETE;~;
    $to = q~            $completed = in_array((int) $state->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);~;
}
s/\Q$from\E/$to/;
