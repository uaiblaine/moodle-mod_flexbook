# CD_no_completion_after_commit: Re-derive no activity completion after a merge.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        (new \completion_info(get_course($cm->course)))->update_state($cm, COMPLETION_UNKNOWN, $userid);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
