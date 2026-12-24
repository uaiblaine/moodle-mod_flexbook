# L41_navigation_forgets_its_way: a page opened from the history, or after a wait, does not know the learner is going back.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        state.direction = direction;
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
