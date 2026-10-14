# EJ_empty_course_unreported: The command line says nothing when the course has no Flexbooks.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($reconcile['cmids'] === []) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
