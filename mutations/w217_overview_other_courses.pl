# W217_overview_other_courses: the overview counts the learners of other courses.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$where = "ra.contextid = :coursecontext AND~;
    $to = q~$where = "(ra.contextid = :coursecontext OR 1 = 1) AND~;
}
s/\Q$from\E/$to/;
