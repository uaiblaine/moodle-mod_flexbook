# W235_arrow_taken_from_a_field: the left arrow turns the page while the learner types.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            case 'ArrowLeft':
                if (ignoreShortcut) {~;
    $to = q~            case 'ArrowLeft':
                if (false) {~;
}
s/\Q$from\E/$to/;
