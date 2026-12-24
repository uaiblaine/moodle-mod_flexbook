# L40_later_visit_saves_nothing: the player does not read from a stored completion that it brought no answers.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            x.answerslogged = thisitem.hasDetails;
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
