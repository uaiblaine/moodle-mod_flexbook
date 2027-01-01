# SKA_identity_cell_markup: A learner's field is parsed as markup in its cell.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~['display', 'filter'].includes(type)~;
    $to = q~type === 'filter'~;
}
s/\Q$from\E/$to/;
