# Work Plan: Development of E-Voucher System for Farm Input Redemption under SAPP II Project (IFAD)

## Background Information

The Ministry of Agriculture, in collaboration with the International Fund for Agricultural Development (IFAD) and other development partners, is implementing the Sustainable Agriculture Production Programme (SAPP II). The SAPP II is a seven-year programme designed to promote climate-resilient, market-oriented agricultural production systems among smallholder farmers in selected districts of Malawi.

The Programme is implemented across four districts which are subdivided into seven, namely Lilongwe (East and West) and Dowa (East and West) in the Central Region, Balaka in the Southern Region, and Mzimba (North and South) in the Northern Region. Its implementation is structured around three core components:

(i) Increased Smallholder Productivity and Climate Resilience,
(ii) Commercialization of Smallholder Farming Systems, and
(iii) Strengthened Institutional Capacity and Knowledge Management.

As part of its strategy to improve access to agricultural inputs, the Programme provides competitive grant financing through two windows, namely the Production Window and the Agro-processing Window under the Farmer Challenge Fund. The Production Window specifically supports farmer organizations with agricultural inputs to boost production, improve yields, and strengthen their participation in agricultural value chains.

## 1. e-Voucher System Development Overview

The e-Voucher System will support the **registration of beneficiaries (in farmer groups)**, generation and allocation of vouchers, and redemption of subsidized farm inputs through accredited agro-dealers using digital platforms (mobile/web). This will be under the SAPP II Project.

## 2. Objectives

- Register farmers under **organized groups (clubs/cooperatives)** up to twenty-five (25) members but subject to review
- Digitize beneficiary data and eligibility verification
- Enable secure voucher generation, allocation and tracking
- Facilitate redemption via mobile devices (USSD/SMS/App) with all fraud mitigation measures being followed
- Improve accountability and transparency in the entire process

## 3. Implementation Approach (Phases)

### Phase 1: Planning & Requirements Gathering (Weeks 1)

**Activities**

- Stakeholder meetings (SAPP II PIU, Extension Officers / Registration Officer, ICT Division)
- Define system scope and architecture
- Identify user roles:
  - Admin
  - Extension Worker / Registration Officer
  - Agro-dealer
  - Beneficiary (Farmer)

**Output**

- Requirements document
- System design specifications

### Phase 2: Beneficiary Registration (Group-Based) (Weeks 1–2)

**Activities**

- Develop registration tools (mobile/web forms)
- Register farmer groups:
  - Group name
  - Group ID
  - Location (District, EPA, Section)
  - Group leader details (Full name, National ID, Phone number, Thumb (Biometric))
- Register individual farmers under groups:
  - Name, National ID, Phone number, Thumb (Biometric)
  - Household size
  - Farm size
  - Group Name
  - Group ID
- Assign **unique Farmer ID + Group ID**

**Verification**

- Community validation (village head / extension worker)
- De-duplication (avoid double registration)
- Culprits should be deregistered from such groups to set a deterrent to others would be in the same categories of crookedness.

**Output**

- Clean beneficiary database
- Group structure mapped

### Phase 3: System Development (Weeks 1–5)

**Modules to Develop**

1. User Management
2. Group Registration Module
3. Beneficiary Management
4. Voucher generation and allocation Engine
5. Redemption Module
6. Dashboard
7. Reporting
8. Fraud alerts module

**Technology Stack (example)**

- Frontend: React
- Backend: PHP/Laravel or Node.js
- Database: MySQL
- Integration: USSD/SMS Gateway

### Phase 4: Voucher generation and allocation (Weeks 2–3)

**Activities**

- Define subsidy packages:
  - Fertilizer
  - Seeds
- Assign vouchers:
  - Per farmer or per group
- Generate:
  - Unique Voucher Codes (QR / SMS-based)

**Output**

- Voucher database
- Allocation reports

### Phase 5: Redemption System Setup (Weeks 1–2)

**Activities**

- Register agro-dealers:
  - Shop name
  - Shop ID
  - Location
  - Device (smartphone/USSD)
- Train agro-dealers on system use
- Enable redemption via:
  - USSD
  - Mobile App
  - Web portal

**Redemption Flow**

1. Farmer presents voucher code
2. Dealer validates via system
3. System confirms eligibility
4. Inputs issued
5. Transaction recorded
6. Instant message is generated and sent to the beneficiary and to central office

### Phase 6: Testing & Pilot (Weeks 1–3)

**Activities**

- System testing (unit + integration)
- Pilot in selected districts
- Collect feedback:
  - Farmers
  - Agro-dealers
  - Extension staff / Registration Officer

**Output**

- Bug fixes
- Improved system

### Phase 7: Deployment & Rollout (Weeks 1–2)

**Activities**

- National rollout
- User training (district level)
- System hosting (e Government data center)

### Phase 8: Monitoring & Evaluation (Ongoing)

**Activities**

- Track:
  - Registered farmers
  - Vouchers issued vs redeemed
- Fraud detection:
  - Duplicate claims
- Generate reports for decision-making

## 4. Work Plan Table (Summary)

| Phase(s) | Activity | Duration | Responsible |
|----------|----------|----------|-------------|
| 1 | Planning & Requirements | 1 Weeks | Ministry ICT Division |
| 2 | System Development | 4 Weeks | Developers Team |
| 3 | Group, Farmer and Agro-Dealer Registration | 2 Weeks | Registration Officer |
| 4 | Voucher Allocation | 2 Week | Program Team |
| 5 | Redemption Setup | 2 Weeks | ICT + Agro-dealers |
| 6 | Testing & Pilot | 2 Weeks | All stakeholders |
| 7 | Deployment | 1 Week | Ministry ICT Division |
| 8 | Monitoring | Ongoing | M&E Team |

## 5. Key Controls (Very Important)

- Use of National ID verification + Thumb
- GPS tagging for farmers and agro-dealers
- Real-time transaction logs
- SMS confirmation to farmers
- Role-based system access

## 6. Success Factors

- Strong involvement of Extension Officers/Registration Office
- Reliable mobile network (USSD fallback is critical)
- Proper farmer sensitization
- Data accuracy during registration
