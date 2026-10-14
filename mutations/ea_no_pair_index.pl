# EA_no_pair_index: The upgrade step forgets the (cmid, userid) index.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $dbman->add_index($table, $pairindex);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
