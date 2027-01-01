# SGS_duplicate_unauthorised: duplicate() copies an interaction without asking for the edit capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        [, , $context] = util::resolve_item_context($id);
        self::require_in_context($context, 'mod/flexbook:edit');

        $item = util::copy_item($id, $context->id);~;
    $to = q~        [, , $context] = util::resolve_item_context($id);

        $item = util::copy_item($id, $context->id);~;
}
s/\Q$from\E/$to/;
