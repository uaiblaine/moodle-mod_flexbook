# FC_any_context_level: a context that is neither a course nor a module, or a module without its course module, is served as the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($context->contextlevel != CONTEXT_MODULE || empty($cm)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
