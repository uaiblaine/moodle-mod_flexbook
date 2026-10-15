# BA_pack_columns_unfiltered: a pack row is stored as the pack wrote it, installed column or not.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $record = new \stdClass();
        foreach ($columns as $name => $column) {~;
    $to = q~        $record = clone $item;
        foreach ($columns as $name => $column) {~;
}
s/\Q$from\E/$to/;
