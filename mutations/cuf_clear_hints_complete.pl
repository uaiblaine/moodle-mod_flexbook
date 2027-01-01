# CUF_clear_hints_complete: A clear tells core the activity is complete, so update_state() keeps a completion.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $completioninfo->update_state($cm, COMPLETION_UNKNOWN, $userid);~;
    $to = q~                $completioninfo->update_state($cm, COMPLETION_COMPLETE, $userid);~;
}
s/\Q$from\E/$to/;
