# ISG_source_guest_readmits: the earlier rule, can_access_course() with active enrolments, which lets a lapsed
# editor back in as a temporary guest where the course has a password-less guest method (K22).
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return is_viewing($context) || is_enrolled($context, null, '', true);~;
    $to = q~        return can_access_course($course, null, '', true);~;
}
s/\Q$from\E/$to/;
