# AYA_completion_state_ignored: The learner's own clear reads every activity as not yet complete.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $completed = (int) $state->completionstate !== COMPLETION_INCOMPLETE;~;
    $to = q~            $completed = false;~;
}
s/\Q$from\E/$to/;
