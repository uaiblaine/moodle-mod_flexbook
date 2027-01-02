# FC_course_end_screen_open: the course default end screen is served to anyone, outside the course too.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        require_login($course, true);~;
    $to = q~        // Mutated: no login.~;
}
s/\Q$from\E/$to/;
