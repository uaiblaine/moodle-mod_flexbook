# L42_back_adds_to_the_history: a page the history asked for gets a new entry, from which Back leads to it again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~window.history[replace ? 'replaceState' : 'pushState']~;
    $to = q~window.history['pushState']~;
}
s/\Q$from\E/$to/;
