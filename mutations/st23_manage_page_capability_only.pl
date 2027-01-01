# ST23_manage_page_capability_only: The course-management page asks :manage alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_flexbook\local\coursestaff::require_staff($coursecontext, 'mod/flexbook:manage');~;
    $to = q~require_capability('mod/flexbook:manage', $coursecontext);~;
}
s/\Q$from\E/$to/;
