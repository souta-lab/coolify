---
type: added
---

Project-specific members

- A user can now be a member of a single project without joining the project's team (issue #6894)
- Project members get project-scoped access only (member: read + deploy, admin: write + delete); servers, private keys, team settings, and other projects stay unreachable
- Project members can be invited from the project page, managed through `/api/v1/projects/{uuid}/members`, and listed with the `list_project_members` MCP tool
