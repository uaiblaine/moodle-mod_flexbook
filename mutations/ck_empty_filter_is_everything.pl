# CK_empty_filter_is_everything: An empty course module list falls through to the queries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (is_array($options['cmids']) && empty($options['cmids'])) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
