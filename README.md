# B2B Sales Kit for WooCommerce

**Transform your WooCommerce store into a powerful B2B sales platform.**

B2B Sales Kit is a comprehensive WordPress plugin that adds advanced B2B and wholesale functionality to WooCommerce, enabling you to serve both retail (B2C) and business (B2B) customers from a single store.

---

## 🚀 Key Features

### Customer Management
- **Customer Groups** - Organize B2B customers into groups with custom pricing and access
- **Registration Roles** - Custom registration forms with role-based field visibility
- **Subaccounts** - Allow business customers to create team accounts with shared orders
- **Approval Workflows** - Review and approve B2B registrations before granting access
- **User Impersonation** - Support customers by viewing their store experience

### Dynamic Pricing
- **Group Pricing** - Set different prices for different customer groups
- **Tiered Pricing** - Quantity-based discounts (buy more, save more)
- **Price Rules Engine** - Advanced rules for complex pricing scenarios
- **Cart Rules** - Minimum order amounts, quantity restrictions, and more
- **Custom Pricing per Product** - Fine-grained control at the product level

### Visibility & Access Control
- **Product Visibility** - Show/hide products based on customer groups
- **Category Visibility** - Control access to entire product categories
- **Payment Method Control** - Enable specific payment methods per group
- **Shipping Method Control** - Restrict shipping options by customer type
- **Guest Access Restrictions** - Require login to view products and prices

### B2B Communication
- **Quote Request System** - Allow customers to request custom quotes
- **Special Offers** - Create exclusive offers for B2B customers
- **Custom Email Templates** - Branded communications for B2B interactions
- **Conversations** - Built-in messaging between customers and admin

### Ordering Tools
- **Quick Order** - Fast bulk ordering with SKU/product search
- **Bulk Order** - CSV upload for large orders
- **Purchase Lists** - Save frequently ordered items for reordering
- **Quick Reorder** - One-click reorder from order history
- **Custom Checkout Fields** - Collect PO numbers, delivery instructions, etc.

### Payment Gateways
- **Purchase Order Gateway** - Accept PO numbers as payment method
- **Invoice Gateway** - Pay later with terms
- **Company Approval Gateway** - Multi-step approval workflow

### Tools & Reporting
- **Import/Export** - Bulk manage products, customers, and pricing
- **Customer Dashboard** - B2B portal with order history, quotes, and more
- **Advanced Reporting** - Track B2B sales, customer spending, and trends
- **Custom Fields** - Add fields to registration, checkout, and quotes

---

## 💡 Use Cases

### Wholesale Distribution
Offer wholesale pricing to registered business customers while maintaining retail pricing for consumers.

### Manufacturing
Provide dealer pricing tiers, custom quotes, and specialized product visibility for different distributor levels.

### Service Businesses
Create different service packages and pricing for B2B clients vs. individual customers.

### Multi-level Sales
Support retailers, distributors, and resellers with different pricing structures from a single store.

---

## 📋 Requirements

- **WordPress**: 6.0 or higher
- **WooCommerce**: 7.0 or higher
- **PHP**: 7.4 or higher
- **MySQL**: 5.7 or higher

---

## 🔧 Installation

### From WordPress Admin

1. Download the latest release ZIP from [Releases](../../releases)
2. Go to **Plugins > Add New** in WordPress admin
3. Click **Upload Plugin** and select the ZIP file
4. Click **Install Now**
5. Activate the plugin

### Manual Installation

1. Download the latest release ZIP
2. Extract to `wp-content/plugins/b2b-sales-kit/`
3. Go to **Plugins** in WordPress admin
4. Activate **B2B Sales Kit**

### First Time Setup

After activation:

1. Go to **WooCommerce > B2B Sales Kit**
2. Navigate to **Settings** and configure general options
3. Create your first customer group under **Groups**
4. Set up pricing rules or group-specific pricing
5. Configure visibility settings for products/categories
6. Customize registration fields if needed

---

## 📚 Documentation

### Quick Start Guides
- [Creating Customer Groups](docs/guides/customer-groups.md)
- [Setting Up Dynamic Pricing](docs/guides/dynamic-pricing.md)
- [Configuring Visibility Rules](docs/guides/visibility-control.md)
- [Custom Registration Forms](docs/guides/registration-forms.md)
- [Enabling Quick Order](docs/guides/quick-order.md)

### Module Documentation
- [User & Group Management](docs/modules/groups.md)
- [Dynamic Rules & Pricing](docs/modules/dynamic-rules.md)
- [Visibility & Access Control](docs/modules/visibility.md)
- [Communication & Offers](docs/modules/communications.md)
- [Tools & Gateways](docs/modules/tools.md)

### Developer Documentation
- [Architecture Overview](docs/architecture/overview.md)
- [Core Helper Functions](docs/architecture/core-helpers.md)
- [Hook Reference](docs/developers/hooks.md)
- [Module Development](docs/developers/creating-modules.md)
- [Database Schema](docs/architecture/database.md)

---

## 🎨 Screenshots

1. **Customer Groups Management** - Organize B2B customers with powerful grouping
2. **Dynamic Pricing Rules** - Set complex pricing rules with ease
3. **Product Visibility Control** - Fine-grained access control per product
4. **B2B Registration Form** - Custom fields and approval workflows
5. **Quick Order Interface** - Fast bulk ordering for B2B customers
6. **Customer Dashboard** - Beautiful B2B portal for customers
7. **Quote Request System** - Handle custom quote requests
8. **Purchase Lists** - Save and reorder frequently bought items

---

## 🛠️ Configuration

### Basic Configuration

```php
// wp-config.php - Optional constants

// Enable debug mode
define( 'B2BSK_DEBUG', true );

// Set custom cache duration (in seconds)
define( 'B2BSK_CACHE_DURATION', 3600 );

// Enable development mode (disables some caching)
define( 'B2BSK_DEV_MODE', true );
```

### Performance Optimization

B2B Sales Kit includes built-in caching for:
- User group lookups
- Product visibility calculations
- Dynamic pricing queries
- Rule evaluations

Cache automatically clears when:
- Group assignments change
- Pricing rules are updated
- Products are modified
- Visibility settings change

### Multi-site Compatibility

B2B Sales Kit is fully compatible with WordPress Multisite. Each site maintains independent:
- Customer groups
- Pricing rules
- Visibility settings
- Plugin configuration

---

## 🌍 Translations

B2B Sales Kit is translation-ready and includes:
- Full `.pot` file for translators
- RTL (Right-to-Left) language support
- WPML compatibility
- Polylang compatibility

### Available Translations
- English (default)
- More coming soon!

**Want to contribute a translation?** Check out our [Translation Guide](docs/contributing/translations.md).

---

## 🤝 Support

### Community Support
- **GitHub Issues**: [Report bugs or request features](../../issues)
- **Discussions**: [Community Q&A and tips](../../discussions)

### Documentation
- **Full Documentation**: [docs/](docs/)
- **FAQ**: [Frequently Asked Questions](docs/faq.md)
- **Troubleshooting**: [Common Issues](docs/troubleshooting.md)

### Premium Support
For priority support, custom development, or white-label solutions:
- 📧 Email: support@b2bsaleskit.com
- 🌐 Website: [https://b2bsaleskit.com](https://b2bsaleskit.com)

---

## 🧪 Development

### Local Development Setup

```bash
# Clone the repository
git clone https://github.com/vzeazy/b2b-sales-kit.git
cd b2b-sales-kit

# Install dependencies (if using build tools)
composer install
npm install

# Run tests
./vendor/bin/phpunit

# Build assets
npm run build
```

### Contributing

We welcome contributions! Please see:
- [Contributing Guidelines](CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Development Workflow](docs/contributing/development.md)

### Code Standards
- WordPress Coding Standards
- PHPDoc for all classes and methods
- Minimum 80% test coverage for new features
- PSR-4 autoloading with `B2BSalesKit` namespace

---

## 🏗️ Architecture

B2B Sales Kit uses a modular architecture with six core teams:

- **Team Alpha**: Core Foundation & APIs
- **Team Bravo**: User & Group Management
- **Team Charlie**: Dynamic Pricing & Rules
- **Team Delta**: Visibility & Access Control
- **Team Echo**: Communication & Offers
- **Team Foxtrot**: Tools, Gateways & Reporting

Each module is independent, well-tested, and follows WordPress best practices.

[Learn more about our architecture](docs/architecture/overview.md)

---

## 📊 Performance

B2B Sales Kit is built for performance:

- ✅ **Optimized Queries** - Efficient database operations with proper indexing
- ✅ **Smart Caching** - Transient-based caching with automatic invalidation
- ✅ **Lazy Loading** - Modules load only when needed
- ✅ **Asset Optimization** - Minified CSS/JS, conditional loading
- ✅ **HPOS Compatible** - Full High-Performance Order Storage support

Typical overhead: **< 50ms** per page load for B2B features.

---

## 🔒 Security

Security is our top priority:

- ✅ **Nonce Verification** - All AJAX actions protected
- ✅ **Capability Checks** - Proper permission validation
- ✅ **Data Sanitization** - All inputs sanitized
- ✅ **Output Escaping** - XSS protection throughout
- ✅ **SQL Injection Prevention** - Prepared statements only
- ✅ **Regular Audits** - Security reviews for each release

**Found a security issue?** Please report privately to security@b2bsaleskit.com

---

## 📈 Roadmap

### Coming Soon
- [ ] REST API for headless commerce
- [ ] GraphQL support
- [ ] Advanced analytics dashboard
- [ ] Mobile app for B2B customers
- [ ] EDI integration
- [ ] ERP system connectors
- [ ] Multi-currency advanced features
- [ ] Subscription-based B2B pricing

[View full roadmap](docs/ROADMAP.md)

---

## 📜 License

**GPL v2 or later**

B2B Sales Kit is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 2 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program. If not, see [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html).

---

## 🙏 Acknowledgments

Built with ❤️ by the B2B Sales Kit team and amazing contributors.

Special thanks to:
- The WordPress community
- WooCommerce developers
- Our beta testers and early adopters
- Everyone who reported bugs and requested features

---

## 📞 Connect With Us

- **Website**: [https://b2bsaleskit.com](https://b2bsaleskit.com)
- **GitHub**: [https://github.com/vzeazy/b2b-sales-kit](https://github.com/vzeazy/b2b-sales-kit)
- **Twitter**: [@b2bsaleskit](https://twitter.com/b2bsaleskit)
- **LinkedIn**: [B2B Sales Kit](https://linkedin.com/company/b2bsaleskit)

---

<p align="center">
  <strong>⭐ Star us on GitHub if B2B Sales Kit helps your business!</strong>
</p>

<p align="center">
  Made with ☕ and ❤️
</p>
