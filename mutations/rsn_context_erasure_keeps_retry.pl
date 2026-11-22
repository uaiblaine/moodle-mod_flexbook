# RSN_context_erasure_keeps_retry: An erasure of the whole activity leaves its retry entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        reconciler_state::forget_learners([(int) $context->instanceid]);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
