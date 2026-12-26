<?php

namespace App\View;

/**
 * Class strings for joined input groups: a leading label add-on, an input, and an
 * attached button (departments/_share, x-copy-field, partials/contact-form; T-086).
 * Kept here, not copied into each view; resources/css/app.css scans app/View.
 * Every border is a real 1px border, so the joined boxes keep their edges in forced
 * colours (T-047). Each element has exactly one border-colour utility.
 */
final class InputGroup
{
    /** The label as a leading add-on from sm (640px) up; a plain label above the input below that (D-019). */
    public const ADDON = 'block text-sm/6 font-medium text-gray-900 dark:text-gray-100 cursor-default sm:-mr-px sm:flex sm:shrink-0 sm:items-center sm:rounded-l-md sm:border sm:border-solid sm:border-gray-500 sm:bg-gray-100 sm:px-3 sm:text-gray-700 dark:sm:bg-gray-800 dark:sm:text-gray-300';

    /** Default add-on width: "To" and "Subject" line up, larger text can still widen it. */
    public const ADDON_WIDTH = 'sm:min-w-20';

    /** An editable input with a button attached on its right. */
    public const FIELD = 'block min-w-0 flex-1 rounded-l-md rounded-r-none border border-solid border-gray-500 bg-white px-3 py-1.5 text-base text-gray-900 placeholder:text-gray-500 sm:text-sm/6 dark:bg-gray-900 dark:text-gray-100 dark:placeholder:text-gray-400 aria-[invalid=true]:border-2 aria-[invalid=true]:border-red-600 dark:aria-[invalid=true]:border-red-400';

    /** The button attached to the right of FIELD. */
    public const BUTTON = '-ml-px inline-flex shrink-0 cursor-pointer items-center rounded-r-md border border-solid border-gray-500 bg-white px-3 text-sm font-semibold text-gray-900 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 transition-colors motion-reduce:transition-none';
}
