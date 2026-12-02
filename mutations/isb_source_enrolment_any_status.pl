# ISB_source_enrolment_any_status: a suspended or ended enrolment still enters the source course of a paste.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return is_viewing($context) || is_enrolled($context, null, '', true);~;
    $to = q~        return is_viewing($context) || is_enrolled($context, null, '', false);~;
}
s/\Q$from\E/$to/;
