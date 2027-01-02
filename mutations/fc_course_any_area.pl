# FC_course_any_area: at course level every area is served, the activity's and the log areas included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($filearea !== 'endscreentext') {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
