// Registers read-only WebMCP tools so a browser AI agent (e.g. Edge's Chat)
// can answer questions about the site's books and writing/talks content
// without scraping the page. No-ops entirely in browsers without WebMCP
// support (document.modelContext). See https://developer.chrome.com/docs/ai/webmcp
document.addEventListener('DOMContentLoaded', function () {
  if (!('modelContext' in document)) return;

  function readJsonData(id) {
    var el = document.getElementById(id);
    return el ? JSON.parse(el.textContent) : [];
  }

  document.modelContext.registerTool({
    name: 'list_books',
    title: 'List books',
    description: "Lists Marcia Mount Shoop's published books, with title, description, category, and page URL.",
    inputSchema: { type: 'object', properties: {}, additionalProperties: false },
    annotations: { readOnlyHint: true },
    async execute() {
      return readJsonData('webmcp-books-data');
    }
  });

  document.modelContext.registerTool({
    name: 'list_writing_and_talks',
    title: 'List writing and talks',
    description: 'Lists blog posts, sermons, and press mentions, optionally filtered by type.',
    inputSchema: {
      type: 'object',
      properties: {
        type: {
          type: 'string',
          enum: ['blog', 'sermon', 'news'],
          description: 'Only return entries of this type. Omit to return all types.'
        }
      },
      additionalProperties: false
    },
    annotations: { readOnlyHint: true },
    async execute(input) {
      var entries = readJsonData('webmcp-writing-data');
      if (input && input.type) {
        entries = entries.filter(function (entry) { return entry.type === input.type; });
      }
      return entries;
    }
  });

  document.modelContext.registerTool({
    name: 'list_pages',
    title: 'List site pages',
    description: "Lists the site's main pages (About, Speaking/Consulting, Contact, etc.) with a short description and URL.",
    inputSchema: { type: 'object', properties: {}, additionalProperties: false },
    annotations: { readOnlyHint: true },
    async execute() {
      return readJsonData('webmcp-pages-data');
    }
  });
});
