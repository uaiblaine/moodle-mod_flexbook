# AYA_completion_state_ignored: The learner's own clear reads every activity as not yet complete.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return (int) $completion->get_data($cm, false, $userid)->completionstate !== COMPLETION_INCOMPLETE;~;
    $to = q~        return false;~;
}
s/\Q$from\E/$to/;
