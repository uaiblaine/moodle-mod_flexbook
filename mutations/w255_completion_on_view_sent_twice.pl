# W255_completion_on_view_sent_twice: a completion on view is sent again while the first is on its way.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (saving) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
