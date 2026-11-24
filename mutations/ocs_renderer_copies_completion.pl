# OCS_renderer_copies_completion: a renderer reads the completion it was built with, not the page's state.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~get: () => state.config.isCompleted,~;
    $to = q~get: () => false,~;
}
s/\Q$from\E/$to/;
