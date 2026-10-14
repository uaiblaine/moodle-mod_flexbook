# DA_upgrade_adds_no_index: The upgrade step forgets the index.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $dbman->add_index($table, $index);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
