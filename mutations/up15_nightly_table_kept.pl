# UP15_nightly_table_kept: the upgrade leaves the table of the nightly search.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $dbman->drop_table($table);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
