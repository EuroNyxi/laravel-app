# EuroNyxi: European Sovereign AI Assistant

## 1. What is EuroNyxi?
EuroNyxi is an open-source, privacy-focused AI assistant designed for **individuals and organizations** in Europe. It enables sovereign, secure, and ethical interactions with AI technologies while ensuring compliance with **GDPR** and European digital rights. Unlike mainstream AI tools, EuroNyxi prioritizes **data ownership**, **transparency**, and **decentralized control**, allowing users to host and manage their own instances without relying on non-European cloud providers or proprietary systems.

Built as a **monolithic Laravel application**, EuroNyxi integrates with European search engines, messaging platforms (e.g., Mattermost, Matrix, Nextcloud Talk), and other digital tools to provide a **unified, self-hosted assistant** for personal and professional use.

---

## 2. What is Digital Sovereignty?
**Digital sovereignty** refers to the ability of individuals, organizations, and governments to **control their own digital data, infrastructure, and technologies** without dependence on foreign entities. Key principles include:
- **Data Ownership**: Users retain full control over their data, including where it is stored and how it is processed.
- **Transparency**: No hidden algorithms, tracking, or proprietary black boxes.
- **Compliance**: Adherence to European regulations like **GDPR**, ePrivacy, and the **Digital Markets Act**.
- **Resilience**: Reduced reliance on non-European cloud providers or closed-source software.

EuroNyxi embodies these principles by:
- Using **European-hosted APIs** (e.g., Mojeek for search).
- Supporting **self-hosting** on European infrastructure (e.g., Hetzner, Scaleway).
- Avoiding dependencies on U.S.-based tech giants (e.g., Google, Microsoft, or OpenAI).

---

## 3. Use Cases for EuroNyxi
### For Individuals
- **Personal AI Assistant**: Manage tasks, schedules, and notes without sharing data with third parties.
- **Privacy-First Search**: Web, document, and knowledge-base searches using **European search engines** (e.g., Mojeek, SearXNG).
- **Unified Messaging**: Aggregate messages from **Matrix, Mattermost, Rocket.Chat, Nextcloud Talk, and DeltaChat** in one interface.
- **Nextcloud Integration**: Seamlessly connect with Nextcloud for file management, contacts, and collaborative tools.

### For Organizations
- **Company-Wide AI Tool**: Deploy on-premises or on European clouds for team collaboration, knowledge management, and workflow automation.
- **Compliance-Ready**: Meet GDPR and sector-specific regulations (e.g., healthcare, legal).
- **Custom Workflows**: Extend with connectors for **CRM, ERP, or internal databases**.
- **Federated Communication**: Bridge internal chats (e.g., Mattermost) with external partners via **Matrix or XMPP**.

### For Developers
- **Extensible Architecture**: Build custom connectors for European services (e.g., Odoo, Sovereign Cloud Stack).
- **Open Standards**: Leverage **ActivityPub**, **WebSockets**, and **OAuth2** for interoperability.
- **Local AI Models**: Integrate with **European LLM providers** (e.g., Mistral AI, Aleph Alpha) or self-hosted models (e.g., via **Hugging Face**).

---

## 4. Technical Notes
### Database Schema
This project uses **UUIDs** (Universally Unique Identifiers) as primary keys for all models instead of auto-incrementing integers. This improves security by avoiding predictable IDs and simplifies distributed data synchronization.

### User Roles
Users can have one of the following roles: `admin`, `user`, or `department_head`. Only admins can assign the `department_head` role.

### Departments Model
The `departments` table supports organizational structures with:
- **UUID-based IDs** for departments and users.
- **Many-to-Many Relationship**: Users can belong to multiple departments, and departments can have multiple users.
- **Department Head**: Each department can have a designated head (user UUID).
- **Pivot Table**: `department_user` links users and departments.

### API Keys
The `api_keys` table stores API keys with the following features:
- **UUID-based IDs** for keys.
- **Optional User/Department Assignment:**
  - A key can be assigned to a **user** (user-specific key).
  - A key can be assigned to a **department** (department-wide key).
  - A key can be **global** (no user or department assigned).
- **Encrypted Storage:** The `key` field is encrypted using Laravel's `encrypted` casting.
- **Active/Inactive Status:** Keys can be enabled or disabled via `is_active`.
- **Admin-Only Management:** Only users with the `admin` role can manage API keys (via policies).

### Agent Configurations
The `agent_configurations` table stores configurations for agents (e.g., allowed models, settings) with the following features:
- **UUID-based IDs** for configurations.
- **Optional User/Department Assignment:**
  - A configuration can be assigned to a **user** (user-specific agent).
  - A configuration can be assigned to a **department** (department-wide agent).
  - A configuration can be **company-wide** (no user or department assigned).
- **Array-Casted Configuration:** The `configuration` field is stored as a JSON array and can be directly accessed as an array in PHP.
- **Ownership-Based Management:** Users can only manage configurations they own (via policies).
- **Department-Wide Access:** Users in a department can manage department-wide agent configurations.

---

## Getting Started
For setup instructions, see [SETUP.md](SETUP.md). To deploy on a fresh Debian server (e.g. Hetzner Cloud), read [docs/deployment.md](docs/deployment.md) - the install script does the rest.

### Key Features (available today)
- **Self-Hosted**: one-command install (`install.sh`) on a plain Debian server: nginx, PHP-FPM, Let's Encrypt, Docker sandbox, firewall.
- **Chat**: streamed responses, parallel sessions, per-chat history.
- **Skills**: marketplace, sideloading, per-agent enablement, encrypted skill secrets.
- **Sandboxed Shell**: agent shell tools run in isolated Docker containers (no network, read-only rootfs).
- **MCP Client**: connect external MCP servers and use their tools in the chat loop.
- **Admin Area**: departments, agent configurations, API-key management.

### Roadmap
- [ ] Messaging connectors for Matrix, Mattermost, Nextcloud Talk and more (unified inbox).
- [ ] Web search as a skill (Mojeek; see the [skills repository](https://github.com/EuroNyxi/skills)).
- [ ] Nextcloud integration (OAuth2 login, file access).
- [ ] Search across chats and knowledge.
- [ ] Plugins for **calendar, tasks, and knowledge graphs**.

---

## Contributing
EuroNyxi is **community-driven**. Contributions are welcome!
- Read [CONTRIBUTING.md](CONTRIBUTING.md) for the workflow, coding standards, and how to add a new connector.
- Report issues or suggest features via [GitHub Issues](https://github.com/EuroNyxi/laravel-app/issues).
- Submit pull requests for bug fixes and new connectors.

---

## License
**AGPL-3.0** - see [LICENSE](LICENSE). Ensures modifications remain open and accessible to the community.

*"Digital sovereignty is not a feature; it's a foundation."*
