# ISB_source_enrolment_any_status: a suspended or ended enrolment still enters the source course of a paste.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!can_access_course($sourcecourse, null, '', true)) {~;
    $to = q~        if (!can_access_course($sourcecourse)) {~;
}
s/\Q$from\E/$to/;
