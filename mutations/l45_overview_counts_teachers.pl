# L45_overview_counts_teachers: the overview counts everybody with a role in the course as a student.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~AND ra.roleid $rolesql"~;
    $to = q~AND (ra.roleid $rolesql OR 1 = 1)"~;
}
s/\Q$from\E/$to/;
