import React from "react";
import { Link } from "react-router-dom";
import { FileText } from "lucide-react";
import { Button } from "../shared/Button";

// Videos and documents shared for one class, shown when there are any.
export default function ClassMaterialsLink({ item }) {
  if (!item.materials_count) return null;

  return (
    <Button size="sm" variant="outline" asChild>
      <Link to={`/live-class/${item.id}/recording#materials`}>
        <FileText className="h-4 w-4" /> Materials ({item.materials_count})
      </Link>
    </Button>
  );
}
