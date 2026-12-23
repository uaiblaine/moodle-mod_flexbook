# UP18_table_drop_unguarded: the step fails on a site that never had the table, or has dropped it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
~;
    $to = q~        $dbman->drop_table($table);
~;
}
s/\Q$from\E/$to/;
