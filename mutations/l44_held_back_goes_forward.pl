# L44_held_back_goes_forward: a learner sent back to a page to complete is taken for one going on.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~state.navigateToInteraction(incomplete.id, false, direction);~;
    $to = q~state.navigateToAnnotation(incomplete.id);~;
}
s/\Q$from\E/$to/;
