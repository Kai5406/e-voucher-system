import PersonIcon from "@mui/icons-material/esm/Person";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import { FormSection, SegmentedField } from "../../../components/form";

/** Which side of the allocation surface the officer is working on. */
export type AllocationMode = "farmer" | "group";

interface AllocationModeFieldProps {
  value: AllocationMode;
  onChange: (next: AllocationMode) => void;
}

/**
 * Shared header section for both allocation forms, so switching between them
 * reads as one surface with two modes rather than two separate screens.
 */
export default function AllocationModeField({ value, onChange }: AllocationModeFieldProps) {
  return (
    <FormSection
      icon={ConfirmationNumberIcon}
      title="Allocation mode"
      description="One farmer at a time, or one package to every eligible member of a group in a single run."
    >
      <SegmentedField<AllocationMode>
        label="Allocation mode"
        hideLabel
        value={value}
        onChange={onChange}
        options={[
          { value: "farmer", label: "One farmer", icon: PersonIcon },
          { value: "group", label: "Whole group", icon: GroupsIcon },
        ]}
      />
    </FormSection>
  );
}
