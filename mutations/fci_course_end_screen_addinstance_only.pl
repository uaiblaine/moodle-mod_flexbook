# FCI_course_end_screen_addinstance_only: The course default end screen is refused to someone who may only manage the defaults.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~['mod/flexbook:manage', 'mod/flexbook:addinstance']~;
    $to = q~['mod/flexbook:addinstance']~;
}
s/\Q$from\E/$to/;
