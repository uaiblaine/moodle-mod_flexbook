# ST08_draft_door_capability_only: The draft-area door asks :edit alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        self::require_in_context($context, 'mod/flexbook:edit');
    }

    /**
     * Validate manage permission~;
    $to = q~        self::validate_context($context);
        if (!has_capability('mod/flexbook:edit', $context)) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
    }

    /**
     * Validate manage permission~;
}
s/\Q$from\E/$to/;
