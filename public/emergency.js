const submitEmergencyReport = async (formData) => {
  try {
    const response = await fetch(
      "https://mdrrmo-api.onrender.com/api/incidents/create.php",
      {
        method: "POST",
        headers: {
          "Content-Type": "application/json"
        },
        body: JSON.stringify({
          emergency_type: formData.emergency_type,
          description: formData.description,
          persons_affected: Number(formData.persons_affected),
          latitude: Number(formData.latitude),
          longitude: Number(formData.longitude),
          gps_accuracy: Number(formData.gps_accuracy),
          photo_path: formData.photo_path || null
        })
      }
    );
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "Failed to submit emergency report.");
    }
    alert("Emergency report submitted successfully!");
    return result;
  } catch (error) {
    console.error("Submission error:", error);
    alert(error.message || "Unable to submit your report.");
    throw error;
  }
};