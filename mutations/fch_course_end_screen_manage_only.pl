# FCH_course_end_screen_manage_only: The course default end screen is refused to someone who may only add a Flexbook.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~has_any_capability(['mod/flexbook:manage', 'mod/flexbook:addinstance'], $context)~;
    $to = q~has_any_capability(['mod/flexbook:manage'], $context)~;
}
s/\Q$from\E/$to/;
