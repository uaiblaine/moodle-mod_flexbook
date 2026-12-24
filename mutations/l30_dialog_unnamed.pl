# L30_dialog_unnamed: the full-screen book has no name.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        root.removeAttr('aria-labelledby').attr('aria-label', $frame.attr('data-name'));
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
