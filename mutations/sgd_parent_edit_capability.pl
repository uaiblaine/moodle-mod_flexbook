# SGD_parent_edit_capability: The projection decides by mod_interactivevideo's edit capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    protected static function item_edit_capability(): string {
        return 'mod/flexbook:edit';
    }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
