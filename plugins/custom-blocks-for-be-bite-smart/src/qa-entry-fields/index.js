import { registerBlockType } from "@wordpress/blocks";
import { createElement as el, useEffect, useRef, useState } from "@wordpress/element";
import { useBlockProps } from "@wordpress/block-editor";
import { useEntityProp } from "@wordpress/core-data";
import { useSelect, useDispatch } from "@wordpress/data";
import { decodeEntities } from "@wordpress/html-entities";
import apiFetch from "@wordpress/api-fetch";
import {
  TextControl,
  TextareaControl,
  SelectControl,
  ComboboxControl,
  ExternalLink,
  Notice,
  Button,
} from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";
import { getSiteLanguages } from "../shared/languages";

// Lock name for lockPostSaving()/unlockPostSaving() below — must be
// unique among any other lock some other plugin/block might register, not
// meaningful beyond that.
const STAGE_REQUIRED_LOCK = "qa-entry-requires-stage";

const DEFAULT_STAGE_SLUG = "preschool";

// This block IS the Q&A Entry edit screen's main content — locked into
// place via the 'template' + template_lock: 'all' args on the qa_entry CPT,
// registered in the separate Custom Post Types for BBS plugin (see its
// includes/qa-entry-cpt.php; this plugin depends on that one being active —
// see this plugin's "Requires Plugins" header). Mirrors custom/episode-fields
// and custom/resource-fields — see those files' header comments for the
// full rationale (locked canvas over a sidebar panel, save() returns null
// since everything here is post meta via useEntityProp).
//
// Stage and Topic tags aren't handled here — both taxonomies are attached
// via register_taxonomy_for_object_type() in qa-entry-cpt.php with default
// show_ui/show_in_rest, so Gutenberg gives them a native sidebar panel
// automatically (same as Episode's Stage panel).

/** Every post of one type, for a dropdown. Titles are decoded, because WordPress stores "&" as "&amp;". */
function usePosts(postType) {
  const posts = useSelect(
    (select) =>
      select("core").getEntityRecords("postType", postType, {
        per_page: -1,
        status: "any",
        orderby: "title",
        order: "asc",
        // Without this, every page's full content is downloaded too.
        _fields: "id,title,status,link,meta",
      }),
    [postType],
  );

  return (posts || []).map((post) => ({
    ...post,
    name:
      (decodeEntities(post.title?.raw) || __("(untitled)", "custom-blocks")) +
      (post.status !== "publish" ? ` (${post.status})` : ""),
  }));
}

/** The page's path ("/learning/downloads/"), to tell apart pages that share a title. */
function pagePath(page) {
  try {
    return new URL(page.link).pathname;
  } catch {
    return "";
  }
}

/** Help text under a field. Sized here because the site's own paragraph size reaches into the editor and would make it as large as the content. */
function helpText(text) {
  return el("span", { style: { fontSize: 13, lineHeight: 1.4, fontWeight: 400 } }, text);
}

/** Add/remove/change handlers for one list saved in post meta. */
function listHandlers(rows, save) {
  return {
    add: (row) => save([...rows, row]),
    update: (index, patch) =>
      save(rows.map((row, i) => (i === index ? { ...row, ...patch } : row))),
    remove: (index) => save(rows.filter((_row, i) => i !== index)),
  };
}

/** One row of a repeatable list: its fields plus a Remove button, grouped and named for screen readers. */
function ListRow({ name, onRemove, children }) {
  return el(
    "div",
    {
      role: "group",
      "aria-label": name,
      style: {
        display: "grid",
        gap: 16,
        justifyItems: "stretch",
        border: "1px solid #ccc",
        padding: 16,
        marginBottom: 16,
      },
    },
    children,
    el(
      Button,
      {
        variant: "link",
        isDestructive: true,
        style: { justifySelf: "start" },
        onClick: onRemove,
        "aria-label": sprintf(
          /* translators: %s: which row, e.g. "Educational Resource 2" */
          __("Remove %s", "custom-blocks"),
          name,
        ),
      },
      __("Remove", "custom-blocks"),
    ),
  );
}

/** The sections of a page (page-sections.php). undefined while loading, null if they couldn't be loaded. */
function usePageSections(pageId) {
  const [loaded, setLoaded] = useState({});

  useEffect(() => {
    // Ignore a slow answer for a page the editor has already switched away from.
    let current = true;
    apiFetch({ path: `/bitesmart/v1/page-sections/${pageId}` })
      .then((sections) => current && setLoaded({ pageId, sections }))
      .catch((error) => {
        // eslint-disable-next-line no-console
        console.error("Could not load the page's sections", error);
        if (current) setLoaded({ pageId, sections: null });
      });
    return () => {
      current = false;
    };
  }, [pageId]);

  return loaded.pageId === pageId ? loaded.sections : undefined;
}

function SectionPicker({ pageId, anchor, onChange }) {
  const sections = usePageSections(pageId);
  const label = __("Section (optional)", "custom-blocks");

  // The list couldn't be loaded: let the editor type the ID instead of being stuck.
  if (sections === null) {
    return el(TextControl, {
      label,
      value: anchor,
      onChange,
      help: helpText(
        __(
          "The list of sections couldn’t be loaded, so type the section’s HTML anchor, or leave this blank for the top of the page.",
          "custom-blocks",
        ),
      ),
    });
  }

  const isListed = !anchor || (sections || []).some(({ id }) => id === anchor);
  const options = [
    { value: "", label: __("Top of page", "custom-blocks") },
    // Keeps a saved section showing while the list loads, or if it's gone.
    ...(isListed ? [] : [{ value: anchor, label: anchor }]),
    ...(sections || []).map((section) => ({
      value: section.id,
      label: section.label ? `${section.label} (${section.id})` : section.id,
    })),
  ];

  let help = __("Loading this page’s sections…", "custom-blocks");
  if (sections) {
    help = sections.length
      ? __("Where on the page the link opens. Type to narrow the list.", "custom-blocks")
      : __("This page has no sections to link to, so the link opens the top.", "custom-blocks");
  }

  return el(
    "div",
    {},
    el(ComboboxControl, {
      label,
      value: anchor,
      options,
      allowReset: false, // "Top of page" does this
      onChange: (value) => onChange(value || ""),
      help: helpText(help),
    }),
    sections &&
      !isListed &&
      el(
        Notice,
        { status: "warning", isDismissible: false },
        sprintf(
          /* translators: %s: section ID */
          __(
            "“%s” isn’t in this page’s list of sections, so the link may just open the top of the page. Pick another section, or check it with “Test this link”.",
            "custom-blocks",
          ),
          anchor,
        ),
      ),
  );
}

function EducationalResourceRow({ index, row, pages, onChange, onRemove }) {
  const isUrl = row.type === "url";
  const page = isUrl ? null : pages.find(({ id }) => id === row.page_id);
  const testUrl = isUrl ? row.url : page && page.link + (row.anchor ? `#${row.anchor}` : "");

  return el(
    ListRow,
    {
      name: `${__("Educational Resource", "custom-blocks")} ${index + 1}`,
      onRemove,
    },
    el(SelectControl, {
      label: __("Links to", "custom-blocks"),
      value: isUrl ? "url" : "page",
      options: [
        { label: __("A page on this site", "custom-blocks"), value: "page" },
        { label: __("Another website (custom URL)", "custom-blocks"), value: "url" },
      ],
      onChange: (type) => onChange({ type }),
    }),
    isUrl
      ? el(TextControl, {
          label: __("URL", "custom-blocks"),
          type: "url",
          value: row.url || "",
          onChange: (url) => onChange({ url }),
          placeholder: "https://...",
        })
      : el(ComboboxControl, {
          label: __("Page", "custom-blocks"),
          value: row.page_id || undefined,
          options: pages.map((option) => ({
            value: option.id,
            label: `${option.name} (${pagePath(option)})`,
          })),
          onChange: (value) => {
            const pageId = value ? Number(value) : 0;
            if (pageId !== row.page_id) {
              onChange({ page_id: pageId, anchor: "" }); // the section belonged to the old page
            }
          },
        }),
    !isUrl &&
      !!row.page_id &&
      el(SectionPicker, {
        pageId: row.page_id,
        anchor: row.anchor || "",
        onChange: (anchor) => onChange({ anchor }),
      }),
    el(TextControl, {
      label: __("Link text", "custom-blocks"),
      value: row.label || "",
      onChange: (label) => onChange({ label }),
      placeholder: isUrl
        ? __("Defaults to “Learn more”", "custom-blocks")
        : __("Defaults to the page title", "custom-blocks"),
    }),
    testUrl &&
      el("div", {}, el(ExternalLink, { href: testUrl }, __("Test this link", "custom-blocks"))),
  );
}

function RecommendedChapterRow({ index, row, chapters, onChange, onRemove }) {
  return el(
    ListRow,
    { name: `${__("Chapter link", "custom-blocks")} ${index + 1}`, onRemove },
    el(ComboboxControl, {
      label: __("Guide Chapter", "custom-blocks"),
      value: row.chapter_id || undefined,
      options: chapters.map((chapter) => ({ value: chapter.id, label: chapter.name })),
      onChange: (value) => onChange({ chapter_id: value ? Number(value) : 0 }),
    }),
    el(TextControl, {
      label: __("Link text (optional)", "custom-blocks"),
      value: row.label || "",
      onChange: (label) => onChange({ label }),
      placeholder: __("Defaults to the chapter number and title", "custom-blocks"),
    }),
  );
}

function QaEntryFieldsEdit() {
  const blockProps = useBlockProps({ className: "qa-entry-fields-editor" });

  // meta can briefly be undefined on the very first render, before the
  // post's entity record resolves in the data store — default to {} so the
  // fields below don't throw and take the block down with them.
  const [meta = {}, setMeta] = useEntityProp("postType", "qa_entry", "meta");
  const languages = getSiteLanguages();
  const synonyms = meta._bitesmart_qa_synonyms_by_lang || {};

  const updateMeta = (key, value) => setMeta({ ...meta, [key]: value });
  const setSynonyms = (code, text) =>
    updateMeta("_bitesmart_qa_synonyms_by_lang", { ...synonyms, [code]: text });

  const resources = meta._bitesmart_qa_educational_resources || [];
  const resourceList = listHandlers(resources, (rows) =>
    updateMeta("_bitesmart_qa_educational_resources", rows),
  );
  const recommended = meta._bitesmart_qa_recommended_chapters || [];
  const chapterList = listHandlers(recommended, (rows) =>
    updateMeta("_bitesmart_qa_recommended_chapters", rows),
  );

  const pages = usePosts("page");
  const chapterNumber = (chapter) => Number(chapter.meta?._bitesmart_chapter_number) || 0;
  const chapters = usePosts("guide_chapter")
    .sort((a, b) => chapterNumber(a) - chapterNumber(b))
    .map((chapter) => ({
      ...chapter,
      // 0 is the Introduction, which has no number.
      name: chapterNumber(chapter) ? `${chapterNumber(chapter)}. ${chapter.name}` : chapter.name,
    }));

  // Stage is how a Q&A Entry gets found at all (see
  // bitesmart_build_stage_card_list() in learning-search.php), so saving is
  // blocked until at least one is picked in the sidebar panel — same
  // lockPostSaving()/unlockPostSaving() mechanism WordPress itself uses
  // for "can't publish yet" states, not a dismissible-and-forgettable
  // alert. Blocks Save Draft too, not just Publish/Update — deliberately
  // strict, per Janet's "when trying to save" (not "when trying to
  // publish").
  const stageTermIds = useSelect(
    (select) => select("core/editor").getEditedPostAttribute("stage") || [],
    [],
  );
  const hasStage = stageTermIds.length > 0;

  const { lockPostSaving, unlockPostSaving, editPost } = useDispatch("core/editor");
  useEffect(() => {
    if (hasStage) {
      unlockPostSaving(STAGE_REQUIRED_LOCK);
    } else {
      lockPostSaving(STAGE_REQUIRED_LOCK);
    }
  }, [hasStage, lockPostSaving, unlockPostSaving]);

  // New entries start on Preschool, the only stage being written for now
  // (2026-12-28). Done here rather than in a save_post hook like Episode's,
  // because the lock above would stop the save that hook waits for. Only
  // once, so an editor who unticks it isn't overruled.
  const defaultStageId = useSelect((select) => {
    if (!select("core/editor").isEditedPostNew()) {
      return undefined;
    }
    return select("core").getEntityRecords("taxonomy", "stage", { slug: DEFAULT_STAGE_SLUG })?.[0]?.id;
  }, []);
  const defaultStageHandled = useRef(false);
  useEffect(() => {
    if (!defaultStageId || defaultStageHandled.current) {
      return;
    }
    defaultStageHandled.current = true;
    if (!hasStage) {
      editPost({ stage: [defaultStageId] }, { undoIgnore: true });
    }
  }, [defaultStageId, hasStage, editPost]);

  return el(
    "div",
    blockProps,

    !hasStage &&
      el(
        Notice,
        { status: "warning", isDismissible: false },
        __(
          "A Stage must be selected before this Q&A Entry can be saved — choose one in the Stage panel in the sidebar.",
          "custom-blocks",
        ),
      ),

    el("h2", { className: "qa-entry-fields-heading" }, __("Q&A Entry Details", "custom-blocks")),
    el(
      "p",
      { className: "qa-entry-fields-hint" },
      __(
        "The question goes in the “Add title” field above. Stages and Topics are in the sidebar panels. To show a question on the After a Bite page, choose the topic “Why dog bites matter”. Everything else is below. All links open in a new tab.",
        "custom-blocks",
      ),
    ),

    el(TextControl, {
      label: __("Answered by", "custom-blocks"),
      // ?? and not ||: a name the editor cleared must stay blank.
      value: meta._bitesmart_qa_answered_by ?? "",
      onChange: (val) => updateMeta("_bitesmart_qa_answered_by", val),
      help: helpText(
        __(
          "Shown before the answer, followed by a colon. Leave blank to show no name.",
          "custom-blocks",
        ),
      ),
    }),

    el(TextareaControl, {
      label: __("Answer", "custom-blocks"),
      value: meta._bitesmart_qa_answer_text || "",
      onChange: (val) => updateMeta("_bitesmart_qa_answer_text", val),
      rows: 8,
      help: helpText(
        __(
          "The complete answer. Leave a blank line between paragraphs. For a bulleted list, start each line with a dash and a space. For a numbered list, start each line with 1. 2. 3. and a space. Don’t type the name here, it’s added for you.",
          "custom-blocks",
        ),
      ),
    }),

    el("hr", { style: { margin: "24px 0" } }),

    el(
      "h3",
      { className: "qa-entry-fields-subheading" },
      __("Educational Resources (optional)", "custom-blocks"),
    ),
    resources.map((row, index) =>
      el(EducationalResourceRow, {
        key: index,
        index,
        row,
        pages,
        onChange: (patch) => resourceList.update(index, patch),
        onRemove: () => resourceList.remove(index),
      }),
    ),
    el(
      Button,
      {
        variant: "secondary",
        onClick: () =>
          resourceList.add({ type: "page", page_id: 0, anchor: "", url: "", label: "" }),
      },
      __("Add Educational Resource", "custom-blocks"),
    ),

    el("hr", { style: { margin: "24px 0" } }),

    el(
      "h3",
      { className: "qa-entry-fields-subheading" },
      __("Recommended Reading/Watching (optional)", "custom-blocks"),
    ),
    recommended.map((row, index) =>
      el(RecommendedChapterRow, {
        key: index,
        index,
        row,
        chapters,
        onChange: (patch) => chapterList.update(index, patch),
        onRemove: () => chapterList.remove(index),
      }),
    ),
    el(
      Button,
      {
        variant: "secondary",
        onClick: () => chapterList.add({ chapter_id: 0, label: "" }),
      },
      __("Add Guide Chapter", "custom-blocks"),
    ),

    el("hr", { style: { margin: "24px 0" } }),

    el("h3", { className: "qa-entry-fields-subheading" }, __("Search Synonyms", "custom-blocks")),
    el(
      "p",
      { className: "qa-entry-fields-hint" },
      __(
        "Internal search-matching phrases, not shown to visitors — not automatically translated, so fill in each language directly.",
        "custom-blocks",
      ),
    ),
    languages.map((lang) =>
      el(TextControl, {
        key: lang.code,
        label: `${__("Synonyms", "custom-blocks")} (${lang.name})`,
        value: synonyms[lang.code] || "",
        onChange: (val) => setSynonyms(lang.code, val),
        placeholder: __("e.g. growl, growling, snapped, aggressive", "custom-blocks"),
      }),
    ),
  );
}

registerBlockType("custom/qa-entry-fields", {
  edit: QaEntryFieldsEdit,
  save: () => null,
});
