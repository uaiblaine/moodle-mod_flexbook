# ST20_course_end_screen_capability_only: The course default end screen is served on the capability alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($context, ['mod/flexbook:manage', 'mod/flexbook:addinstance']);~;
    $to = q~        require_capability('mod/flexbook:manage', $context);~;
}
s/\Q$from\E/$to/;
