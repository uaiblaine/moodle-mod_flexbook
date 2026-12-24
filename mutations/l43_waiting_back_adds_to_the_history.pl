# L43_waiting_back_adds_to_the_history: so does one that waited for another page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~queued.direction, queued.replace);~;
    $to = q~queued.direction);~;
}
s/\Q$from\E/$to/;
