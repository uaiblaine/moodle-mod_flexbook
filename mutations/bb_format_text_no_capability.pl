# BB_format_text_no_capability: format_text formats under a Flexbook the caller cannot open.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        require_capability('mod/flexbook:view', $context);
    } else if ($context->contextlevel == CONTEXT_COURSE) {~;
    $to = q~        $context = $context;
    } else if ($context->contextlevel == CONTEXT_COURSE) {~;
}
s/\Q$from\E/$to/;
