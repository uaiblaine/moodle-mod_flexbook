# FC_course_end_screen_refused: the course default end screen is not found for its own learners.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($filearea !== 'endscreentext') {~;
    $to = q~        if (true) {~;
}
s/\Q$from\E/$to/;
