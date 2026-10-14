# AE_settings_named_context: The course settings capability is checked in whatever context the request names.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $coursecontext = $context->get_course_context(false);~;
    $to = q~            $coursecontext = $context;~;
}
s/\Q$from\E/$to/;
