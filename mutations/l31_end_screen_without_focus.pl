# L31_end_screen_without_focus: the end screen opens without the focus.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $endscreen[0]?.focus({preventScroll: true});
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
