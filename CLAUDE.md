# CLAUDE.md

This file provides comprehensive guidance to Claude Code (claude.ai/code) when working with the B2B Sales Kit WordPress plugin repository.

## 📑 Table of Contents

1. [Current Context](#current-context)
2. [Project Overview](#project-overview)
3. [Task Planning & Progress Management](#task-planning--progress-management)
4. [Development Commands](#development-commands)
5. [Technical Standards](#technical-standards)
6. [High-Level Architecture](#high-level-architecture)
7. [Database Architecture](#database-architecture)
8. [Core Helper Functions](#core-helper-functions)
9. [Team Responsibilities & Boundaries](#team-responsibilities--boundaries)
10. [Module Communication](#module-communication)
11. [Security & Performance Guidelines](#security--performance-guidelines)
12. [Testing Requirements](#testing-requirements)
13. [Common Development Tasks](#common-development-tasks)
14. [Important Notes](#important-notes)
15. [Module Dependencies](#module-dependencies)

## Current Context

**Project Status**: Production-ready with all major modules implemented
**Architecture**: Mature modular system with comprehensive B2B functionality
**Key Files**: `b2b-sales-kit.php`, `includes/core/`, `includes/admin/`, all module directories

## Project Overview

B2B Sales Kit is a comprehensive B2B & Wholesale plugin for WooCommerce with a fully implemented modular architecture. All 6 teams have delivered their modules with production-ready functionality:

- **Team Alpha**: Plugin Foundation & Core
- **Team Bravo**: User & Group Management  
- **Team Charlie**: Pricing & Dynamic Rules
- **Team Delta**: Visibility & Access Control
- **Team Echo**: Communication & Offers
- **Team Foxtrot**: Tools, Gateways & Reporting

### Core Architecture Principles
1. **Modular Design** - Each feature is a distinct, independent module
2. **WordPress Standards** - Full compliance with WordPress coding standards
3. **Performance First** - Optimized queries, caching, efficient algorithms
4. **Security By Design** - Proper sanitization, escaping, capability checks
5. **Extensibility** - Rich hook system for customization
6. **Team Collaboration** - Clear module boundaries and dependencies

## Task Planning & Progress Management

### 🎯 Core Responsibilities

When working on the B2B Sales Kit project, you MUST:

#### 1. **Understand Current Task Context**
- Identify which team's work you're supporting (Alpha/Bravo/Charlie/Delta/Echo/Foxtrot)
- Reference the relevant team plan in `docs/plans/[team].md`
- Understand the current development phase and dependencies
- Check for any blockers or prerequisite work needed

#### 2. **Progress Tracking & Updates**
After completing ANY significant work (code changes, file creation, planning), provide:

```
## 📋 Progress Update

**Team**: [Alpha/Bravo/Charlie/Delta/Echo/Foxtrot]
**Module**: [Core/Groups/Dynamic Rules/Visibility/Communications/Tools]
**Task Completed**: [Brief description]
**Files Modified**: [List of changed files]
**Dependencies Affected**: [Any modules that depend on this change]
**Next Steps**: [What should happen next]
**Blockers**: [Any issues preventing progress]
```

#### 3. **Planning Approval Process**
BEFORE making significant changes, you MUST request approval for:

- **New database schema** or meta key changes
- **New module interfaces** or public API changes  
- **Breaking changes** that affect other teams
- **New dependencies** or third-party libraries
- **Performance-critical** implementations
- **Security-sensitive** functionality

##### Approval Request Format:
```
## 🔍 Planning Approval Needed

**Proposed Change**: [Clear description]
**Affected Teams**: [Which teams this impacts]
**Database Changes**: [Any schema/meta key changes]
**Breaking Changes**: [Compatibility impacts]
**Alternative Approaches**: [Other options considered]
**Risk Assessment**: [Potential issues]

**Proceed with this approach? [YES/NO]**
```

#### 4. **Context Maintenance**
Always maintain awareness of:
- **Current sprint/milestone** status
- **Team dependencies** and coordination needs
- **Shared resources** (helper functions, APIs, database schema)
- **Code quality standards** and testing requirements
- **Documentation updates** needed

### ⚠️ Critical Guidelines

#### DO:
✅ Reference existing team plans and documentation before starting work  
✅ Provide regular progress updates after meaningful work  
✅ Request approval for architectural decisions  
✅ Follow established coding standards and patterns  
✅ Consider impact on other teams and modules  
✅ Update documentation when making changes  
✅ Write tests for new functionality  

#### DON'T:
❌ Make breaking changes without approval  
❌ Ignore module dependencies and boundaries  
❌ Skip progress updates after completing work  
❌ Proceed with major decisions without consultation  
❌ Violate established coding standards  
❌ Create technical debt or shortcuts  
❌ Work in isolation without considering team coordination  

### 🔄 Session Continuity

At the START of each session:
1. **Assess current state** - What was completed previously?
2. **Identify active tasks** - What work is in progress?
3. **Check dependencies** - Are there any blockers?
4. **Plan session work** - What should be accomplished?

At the END of each session:
1. **Summarize progress** - What was completed?
2. **Update status** - What's the current state?
3. **Identify next steps** - What comes next?
4. **Flag blockers** - What needs attention?

## Development Commands

**⚠️ Configuration Required**: The following commands require `package.json` and `composer.json` files to be created first. These build configuration files are currently missing from the codebase.

### Build & Development
```bash
# Install dependencies (requires composer.json)
composer install
npm install

# Development mode (requires package.json scripts)
npm run dev

# Build for production (requires webpack config)
npm run build

# Build SCSS (requires sass configuration)
npm run sass:build
npm run sass:watch

# Generate language files (WordPress CLI required)
wp i18n make-pot . languages/b2b-sales-kit.pot

# Create distribution package (requires build scripts)
npm run package
```

### Testing
```bash
# Run PHP unit tests
./vendor/bin/phpunit

# Run JavaScript tests
npm test
npm run test:watch
npm run test:coverage

# Check code coverage (minimum 80% required)
./vendor/bin/phpunit --coverage-html coverage/
```

### Code Quality
```bash
# PHP linting (WordPress standards)
npm run lint:php
./vendor/bin/phpcs --standard=WordPress

# JavaScript linting
npm run lint:js

# CSS/SCSS linting  
npm run lint:css
```

## Technical Standards

### PHP Standards
- **PHP 8.0+** minimum requirement
- **WordPress Coding Standards** strictly enforced
- **PSR-4 Autoloading** with namespace `B2BSalesKit`
- **PHPDoc** required for all classes and methods
- **Error handling** using `WP_Error` for failures

### WordPress Integration
- **Custom Post Types** for groups, rules, offers
- **User/Post Meta** for B2B-specific data
- **Transients** for caching expensive operations
- **Options API** for plugin settings
- **Hook System** for module communication

### Security Requirements
```php
// Input sanitization
$input = sanitize_text_field( $_POST['field'] );

// Output escaping  
echo esc_html( $content );

// Nonce verification
wp_verify_nonce( $_POST['nonce'], 'action_name' );

// Capability checks
if ( ! current_user_can( 'manage_woocommerce' ) ) {
    return;
}
```

### Database Naming Conventions
```php
// User Meta Keys
'_b2bsk_is_b2b'             // 'yes'/'no' - B2B user flag
'_b2bsk_group_id'           // User's assigned group ID
'_b2bsk_account_type'       // 'main'/'subaccount'
'_b2bsk_parent_account_id'  // Parent user ID for subaccounts
'_b2bsk_account_approved'   // 'yes'/'no'/'pending'
'_b2bsk_customergroup'      // Alternative group meta
'_b2bsk_field_{field_id}'   // Custom registration field values

// Post Meta Keys
'_b2bsk_rule_type'          // Rule type identifier
'_b2bsk_rule_value'         // Rule value/amount
'_b2bsk_applies_to_who_type' // 'groups'/'all_registered'/'b2b_users'
'_b2bsk_applies_to_who_ids' // Target IDs (serialized array)
'_b2bsk_custom_pricing_{group_id}' // Group-specific pricing

// Options
'b2b_sales_kit_general_settings'    // General plugin settings
'b2b_sales_kit_registration_settings' // Registration settings
'b2b_sales_kit_visibility_settings' // Visibility settings
'b2b_sales_kit_license_settings'    // License information

// Transients (with user/context specificity)
'b2b_sales_kit_user_visibility_' . $user_id    // User visibility cache
'b2b_sales_kit_user_groups_' . $user_id        // User groups cache
'b2b_sales_kit_user_spent_' . $user_id         // User spending cache
'b2b_sales_kit_b2b_users_count'                // B2B users count cache
'b2b_sales_kit_pending_users_count'            // Pending users count cache
```

## High-Level Architecture

### Core Plugin Structure
```
b2b-sales-kit/
├── b2b-sales-kit.php                 # Main plugin file with PSR-4 autoloader
├── includes/
│   ├── core/                    # Team Alpha - Foundation (✅ Complete)
│   │   ├── class-b2bsk-core.php
│   │   ├── class-b2bsk-helper.php
│   │   └── class-b2bsk-activator.php
│   ├── admin/                   # Shared admin functionality (✅ Complete)
│   ├── frontend/                # Shared frontend functionality (✅ Complete)
│   ├── modules/                 # All modules implemented and functional
│   │   ├── groups/              # Team Bravo - User & Group Management (✅ Complete)
│   │   ├── dynamic-rules/       # Team Charlie - Pricing & Rules (✅ Complete)
│   │   ├── visibility/          # Team Delta - Access Control (✅ Complete)
│   │   ├── emails/              # Team Echo - Communication (✅ Complete)
│   │   └── tools/               # Team Foxtrot - Tools & Import/Export (✅ Complete)
│   ├── gateways/                # Custom payment gateways (✅ Complete)
│   └── shortcodes/              # Shortcode system (✅ Complete)
├── assets/                      # CSS/JS assets with admin/frontend separation
├── templates/                   # WooCommerce template overrides
├── docs/                        # Comprehensive documentation
└── languages/                   # Translation files
```

### Key Design Patterns
1. **Singleton Pattern** - Core classes use singleton
2. **PSR-4 Autoloading** - Namespace: `B2BSalesKit\Module\ClassName`
3. **Event-Driven Architecture** - WordPress hooks for module communication
4. **Transient Caching** - For expensive queries and calculations

## Database Architecture

### Custom Post Types
- `b2bsk_group` - Customer groups
- `b2bsk_reg_role` - Registration roles
- `b2bsk_reg_field` - Custom registration fields
- `b2bsk_price_rule` - Dynamic pricing rules
- `b2bsk_offer` - Offers/bundles
- `b2bsk_quote_field` - Quote form fields

### Key Meta Keys
```php
// User Meta
'_b2bsk_account_type'      // 'main', 'subaccount'
'_b2bsk_parent_account_id' // For subaccounts
'_b2bsk_group_id'         // User's B2B group
'_b2bsk_account_approved'  // 'yes', 'no', 'pending'

// Post Meta  
'_b2bsk_rule_type'        // Rule type identifier
'_b2bsk_rule_conditions'  // Serialized conditions
'_b2bsk_visibility'       // Visibility settings
```

## Core Helper Functions

Access pattern: `b2bsk()->get_core()->get_helper()->function_name()` or static calls to `B2BSalesKit\Core\B2BSK_Helper::`

### Essential Helpers
```php
// User & Group Functions
B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id )
B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id )
B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $user_id )

// Product & Pricing
B2BSalesKit\Core\B2BSK_Helper::get_product_group_price( $product_id, $group_id )
B2BSalesKit\Core\B2BSK_Helper::get_applicable_rules( $rule_type, $context )

// Visibility & Access
B2BSalesKit\Core\B2BSK_Helper::is_product_visible_to_user( $product_id, $user_id )
B2BSalesKit\Core\B2BSK_Helper::get_product_visibility_ids_for_user( $user_id )

// Utilities
B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients()
B2BSalesKit\Core\B2BSK_Helper::currency_format( $price )
```

## Team Responsibilities & Boundaries

### Team Alpha - Foundation & Core
- Plugin bootstrap and activation
- Core helper functions and APIs
- Admin framework and settings system
- Licensing and updates
- **Provides**: Foundation for all other teams

### Team Bravo - User & Group Management  
- Customer groups (CPT: `b2bsk_group`)
- Registration roles and fields
- User profile integration
- Subaccounts system
- **Depends on**: Team Alpha core

### Team Charlie - Pricing & Dynamic Rules
- Dynamic pricing rules (CPT: `b2bsk_price_rule`)
- Tiered pricing and discounts
- Cart-level rules and validation
- **Depends on**: Team Alpha core, Team Bravo groups

### Team Delta - Visibility & Access Control
- Product/category visibility
- Payment/shipping method control
- Guest access restrictions
- **Depends on**: Team Alpha core, Team Bravo groups

### Team Echo - Communication & Offers
- Quote request system
- Special offers (CPT: `b2bsk_offer`)
- **Depends on**: Team Alpha core, Team Bravo groups

### Team Foxtrot - Tools, Gateways & Reporting
- Import/export tools
- Custom payment gateways
- Reporting and analytics
- **Depends on**: All other teams for data

## Module Communication

### Hook System
```php
// Actions - notify other modules of events
do_action( 'b2bsk_user_assigned_to_group', $user_id, $group_id );
do_action( 'b2bsk_group_updated', $group_id );
do_action( 'b2bsk_rule_applied', $rule_id, $context );

// Filters - allow modification of data
$price = apply_filters( 'b2bsk_product_price', $price, $product_id, $user_id );
$visible = apply_filters( 'b2bsk_is_product_visible', $visible, $product_id, $user_id );
```

### Direct Module Access
```php
// Access modules through core registry
$groups_module = b2bsk()->get_core()->get_module('groups');
$pricing_module = b2bsk()->get_core()->get_module('dynamic_rules');
$visibility_module = b2bsk()->get_core()->get_module('visibility');

// Global accessor pattern
B2BSalesKit\Core\B2BSK_Helper::is_b2b_user($user_id);
B2BSalesKit\Core\B2BSK_Helper::get_user_group($user_id);
```

## Security & Performance Guidelines

### Security Requirements
- All AJAX actions must use nonces: `wp_verify_nonce()`
- Sanitize inputs: `sanitize_text_field()`, `sanitize_email()`
- Escape outputs: `esc_html()`, `esc_attr()`, `esc_url()`
- Capability checks: `current_user_can('manage_woocommerce')`

### Performance Optimization
- Use transients for caching: `set_transient()`, `get_transient()`
- Avoid N+1 queries - batch operations where possible
- Clear caches when data changes
- Use `WP_Query` with specific fields when full post objects aren't needed

### Caching Strategy
```php
// Set cache
set_transient( 'b2b_sales_kit_user_groups_' . $user_id, $data, HOUR_IN_SECONDS );

// Get cache with fallback
$data = get_transient( 'cache_key' );
if ( false === $data ) {
    $data = expensive_operation();
    set_transient( 'cache_key', $data, HOUR_IN_SECONDS );
}

// Clear related caches when data changes
delete_transient( 'b2b_sales_kit_user_visibility_' . $user_id );
```

### Query Optimization
- Use `get_posts()` instead of `WP_Query` when pagination isn't needed
- Limit returned fields: `'fields' => 'ids'`
- Use meta queries efficiently
- Cache expensive operations

## Testing Requirements

### Coverage Standards
- **80% minimum** overall code coverage
- **90% coverage** for core helper functions
- **Unit tests** for all public methods
- **Integration tests** for module interactions

### Test Structure
```php
// Unit test example
class B2BSK_Helper_Test extends WP_UnitTestCase {
    public function test_is_b2b_user_returns_true_for_b2b_user() {
        $user_id = $this->factory->user->create();
        update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
        
        $result = B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );
        
        $this->assertTrue( $result );
    }
}
```

### Documentation Requirements

#### Code Documentation
- **PHPDoc** for all classes, methods, and functions
- **Inline comments** for complex logic
- **README files** for each module directory
- **API documentation** updates when adding public methods

#### User Documentation
- Update relevant docs in `docs/` directory
- Maintain team plans in `docs/plans/`
- Keep API reference current
- Document database schema changes

## Common Development Tasks

### Adding a New Module
1. Create directory in `includes/modules/module-name/`
2. Create main class extending `B2BSK_Module_Base`
3. Register in core loader
4. Add admin and public subdirectories as needed
5. Write unit tests

### Creating a Custom Post Type
1. Use admin class `register_cpt()` helper method
2. Add to appropriate module's init method
3. Create admin list table customizations
4. Add metaboxes for custom fields

### Adding Settings
1. Use `B2BSK_Settings` API wrapper
2. Register settings in module constructor
3. Add to appropriate settings tab
4. Include validation callbacks

### Implementing Dynamic Rules
1. Extend `B2BSK_Rule_Base` class
2. Implement `evaluate()` and `apply()` methods
3. Register rule type with rules engine
4. Add admin UI components

## Important Notes

- **Text Domain**: Always use `b2b-sales-kit` for translations
- **Hooks Prefix**: Use `b2bsk_` prefix for all custom hooks
- **Transient Prefix**: Use `b2b_sales_kit_` prefix for transients
- **JavaScript Globals**: Prefix with `b2bsk` object
- **CSS Classes**: Prefix with `b2bsk-`
- **Database Options**: Prefix with `b2b_sales_kit_`

## Module Dependencies

```
Core (Alpha) → All other modules depend on Core
Groups (Bravo) → Required by Dynamic Rules, Visibility, Communications
Dynamic Rules (Charlie) → May affect Visibility settings
```

Always check module dependencies before making changes that could affect other teams.

## Error Handling Patterns

### Standard Error Response
```php
// Return WP_Error on failure
if ( ! $success ) {
    return new WP_Error( 'b2bsk_error', __( 'Operation failed', 'b2b-sales-kit' ) );
}

// Check for errors
if ( is_wp_error( $result ) ) {
    error_log( 'B2B Sales Kit Error: ' . $result->get_error_message() );
    return false;
}
```

### Logging
```php
// WordPress debug logging
if ( WP_DEBUG && WP_DEBUG_LOG ) {
    error_log( 'B2B Sales Kit: ' . $message );
}

// WooCommerce logger
$logger = wc_get_logger();
$logger->error( 'Error message', array( 'source' => 'b2bsk' ) );
```

## Implementation Status & Architecture Details

### ✅ Fully Implemented Modules

**Team Alpha - Core Foundation**
- `B2BSK_Core` - Main plugin coordinator with module registry
- `B2BSK_Helper` - 50+ utility functions for B2B operations
- `B2BSK_Admin` - Admin framework with settings API
- `B2BSK_Settings` - Settings management system

**Team Bravo - User & Group Management**
- `B2BSK_Groups_Module` - Complete group management system
- `B2BSK_User_Profile_Integration` - WP user integration
- `B2BSK_User_Approval_System` - Approval workflows
- `B2BSK_Subaccounts_Module` - Multi-level account system
- `B2BSK_Registration_Roles_Module` - Custom registration roles
- `B2BSK_Registration_Fields_Module` - Dynamic form fields

**Team Charlie - Dynamic Rules & Pricing**
- `B2BSK_Dynamic_Rules_Module` - Advanced rules engine
- `B2BSK_Dynamic_Pricing` - Product-level pricing engine
- `B2BSK_Cart_Rules` - Cart validation and modification
- `B2BSK_Tiered_Pricing` - Quantity-based pricing tiers

**Team Delta - Visibility & Access Control**
- `B2BSK_Visibility_Module` - Central visibility coordinator
- `B2BSK_Product_Visibility` - Product/category access control
- `B2BSK_Payment_Visibility` - Payment method restrictions
- `B2BSK_Shipping_Visibility` - Shipping method control

**Team Echo - Communications & Offers**
- `B2BSK_Module_Conversations` - Customer communication system
- `B2BSK_Module_Offers` - Special offers and bundles
- `B2BSK_Module_Quote_Request` - Quote request system
- `B2BSK_Module_Quote_Fields` - Custom quote form fields
- `B2BSK_Module_Emails` - WooCommerce email integration

**Team Foxtrot - Tools & Gateways**
- `B2BSK_Tools_Module` - Import/export functionality
- `B2BSK_Gateway_Manager` - Payment gateway coordinator
- Custom gateways: Invoice, Purchase Order, Company Approval
- `B2BSK_Module_Coupons` - Advanced coupon management

### 🏗️ Architectural Patterns in Use

**Bootstrap Pattern**
```php
// Main plugin file uses global accessor
function b2bsk() {
    return B2BSK_Main_Plugin::get_instance();
}

// Modules accessed via core registry
b2bsk()->get_core()->get_module('groups');
```

**Helper Function Pattern**
```php
// Centralized utility functions
B2BSalesKit\Core\B2BSK_Helper::is_b2b_user($user_id);
B2BSalesKit\Core\B2BSK_Helper::get_user_group($user_id);
B2BSalesKit\Core\B2BSK_Helper::get_applicable_rules($type, $context);
```

**Module Communication**
```php
// Hook-based communication
apply_filters('b2bsk_applicable_rules', $rules, $type, $context);
do_action('b2bsk_user_assigned_to_group', $user_id, $group_id);
```

**Caching Strategy**
```php
// User-specific transients with automatic clearing
set_transient('b2b_sales_kit_user_visibility_' . $user_id, $data, HOUR_IN_SECONDS);
// Helper method clears all plugin transients
B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();
```

### 📊 Database Schema Implementation

**Custom Post Types**: All registered and functional
- `b2bsk_group`, `b2bsk_price_rule`, `b2bsk_reg_role`, etc.

**Meta Key System**: Comprehensive and consistent
- User meta: `_b2bsk_is_b2b`, `_b2bsk_group_id`, `_b2bsk_account_type`
- Post meta: `_b2bsk_rule_type`, `_b2bsk_applies_to_who_type`
- Product meta: `_b2bsk_custom_pricing_{group_id}`

**Options System**: Well-organized settings
- `b2b_sales_kit_general_settings`, `b2b_sales_kit_registration_settings`, etc.

### 🔧 Missing Configuration Files

To enable the documented build commands, create these files:

1. **composer.json** - PHP dependencies and autoloading
2. **package.json** - NPM scripts and JS dependencies  
3. **webpack.config.js** - Asset bundling configuration
4. **phpunit.xml** - Unit testing configuration
5. **.eslintrc.js** - JavaScript linting rules
6. **.stylelintrc.js** - CSS/SCSS linting rules

---

**Remember**: This plugin has a mature, production-ready architecture with all major modules implemented. The main requirement is adding build configuration files to enable the documented development workflow. Always consider module interdependencies when making changes, as the system is highly integrated.
- you don't need to specify the WORDPRESS_PATH when running wp cli commands from this project/directory. you can run the wp cli commands directly as you are in the plugins folder.