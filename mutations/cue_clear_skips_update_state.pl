# CUE_clear_skips_update_state: A clear leaves core's activity completion state as it was.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $completioninfo->update_state($cm, COMPLETION_UNKNOWN, $userid);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
