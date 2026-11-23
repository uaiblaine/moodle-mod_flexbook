# FCG_course_end_screen_any_user: The course default end screen is served to anyone who may enter the course, its learners included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!has_any_capability(['mod/flexbook:manage', 'mod/flexbook:addinstance'], $context)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
